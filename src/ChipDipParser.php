<?php

namespace Last1971\ChipDipParser;

use DiDom\Document;
use DiDom\Exceptions\InvalidSelectorException;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Response;

class ChipDipParser
{
    private array $config;
    private Client $client;
    private Response $response;

    public function __construct()
    {
        $this->config = require_once __DIR__ . '/../config/chipdip.php';

        // Optional app override
        if (file_exists(__DIR__ . '/../../../../config/chipdip.php')) {
            $appConfig = require __DIR__ . '/../../../../config/chipdip.php';
            $this->config = array_merge($this->config, $appConfig);
        }

        $baseUri = $this->config['base-uri'] ?? 'https://www.chipdip.ru/';
        $cookieDomain = $this->config['cookie-domain'] ?? 'www.chipdip.ru';

        // TownId affects availability/terms
        $jar = CookieJar::fromArray(
            ['TownId' => (string)($this->config['town-id'] ?? 0)],
            $cookieDomain
        );

        $this->client = new Client([
            'base_uri' => $baseUri,
            'cookies' => $jar,
            // Temporarily disabled hardcoded proxy for local connectivity checks.
            // 'proxy' => [
            //     'http'  => 'http://212.109.195.4:3128',
            //     'https' => 'http://212.109.195.4:3128',
            // ],
            'http_errors' => false,
            'allow_redirects' => true,
            'timeout' => 20,
            'decode_content' => true,

            'headers' => [
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
                'Accept-Language' => 'ru-RU,ru;q=0.9,en-US;q=0.8,en;q=0.7',
                'Cache-Control' => 'no-cache',
                'Pragma' => 'no-cache',
                'Referer' => 'https://www.chipdip.ru/',
                'Upgrade-Insecure-Requests' => '1',
                'Connection' => 'keep-alive',
            ],
        ]);
    }

    private function byNameRequest(string $search): self
    {
        $this->response = $this->client->request(
            'GET',
            'search',
            ['query' => ['searchtext' => $search]]
        );
        return $this;
    }

    private function byProductUrlRequest(string $url): self
    {
        $this->response = $this->client->request('GET', $url);
        return $this;
    }

    /**
     * @throws InvalidSelectorException
     */
    private function parseProductHtml(): array
    {
        $html = (string)$this->response->getBody()->getContents();
        $parser = new ChipDipProductParser($html);
        return $parser(); // __invoke()
    }

    /**
     * @throws InvalidSelectorException
     */
    private function parseSearchResultsToProducts(int $limit = 20): array
    {
        $html = (string)$this->response->getBody()->getContents();
        $document = new Document($html);

        $links = $document->find('a[href^="/product/"]');

        $seen = [];
        $productUrls = [];

        foreach ($links as $a) {
            $href = trim((string)$a->attr('href'));
            if ($href === '') continue;

            $full = 'https://www.chipdip.ru' . $href;

            // Remove fragments
            $hashPos = strpos($full, '#');
            if ($hashPos !== false) $full = substr($full, 0, $hashPos);

            // Deduplicate
            if (isset($seen[$full])) continue;
            $seen[$full] = true;

            $productUrls[] = $full;
            if (count($productUrls) >= $limit) break;
        }

        $out = [];
        foreach ($productUrls as $url) {
            $out[] = $this->parseProductUrl($url);
            usleep((int)($this->config['ttl'] ?? 500000)); // default 0.5s
        }

        return $out;
    }

    /**
     * Public: parse a modern product page by URL
     * @throws GuzzleException
     * @throws InvalidSelectorException
     */
    public function parseProductUrl(string $url): array
    {
        $this->byProductUrlRequest($url);

        $status = $this->response->getStatusCode();
        if ($status !== 200) {
            $body = (string)$this->response->getBody()->getContents();
            return [
                'error' => 'HTTP ' . $status,
                'url' => $url,
                'body_start' => substr($body, 0, 300),
            ];
        }

        return $this->parseProductHtml();
    }

    /**
     * Public: search by name on /search and parse product cards
     * @throws GuzzleException
     * @throws InvalidSelectorException
     */
    public function searchByName(string $search, int $limit = 20): array
    {
        if (mb_strlen($search) < 2) {
            throw new Exception('Short search string');
        }

        $this->byNameRequest($search);

        $status = $this->response->getStatusCode();
        if ($status !== 200) {
            $body = (string)$this->response->getBody()->getContents();
            return [
                'error' => 'HTTP ' . $status,
                'search' => $search,
                'body_start' => substr($body, 0, 300),
            ];
        }

        return $this->parseSearchResultsToProducts($limit);
    }
}
