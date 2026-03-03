<?php

namespace Last1971\ChipDipParser;

use DiDom\Document;
use DiDom\Exceptions\InvalidSelectorException;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Response;

class CompelParser
{
    private array $config;
    private Client $client;
    private CookieJar $jar;
    private string $userAgent;
    private ?string $apiVersion = null;
    private bool $isLoggedIn = false;
    private ?Response $response = null;

    public function __construct()
    {
        $this->config = require __DIR__ . '/../config/compel.php';

        if (file_exists(__DIR__ . '/../../../../config/compel.php')) {
            $appConfig = require __DIR__ . '/../../../../config/compel.php';
            $this->config = array_replace_recursive($this->config, $appConfig);
        }

        $cookieDomain = $this->config['cookie-domain'] ?? 'sds.compel.ru';
        $this->jar = CookieJar::fromArray([], $cookieDomain);

        $clientConfig = [
            'base_uri' => $this->config['base-uri'] ?? 'https://sds.compel.ru/',
            'cookies' => $this->jar,
            'http_errors' => false,
            'allow_redirects' => true,
            'timeout' => 25,
            'decode_content' => true,
            'headers' => [
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
                'Accept-Language' => 'ru-RU,ru;q=0.9,en-US;q=0.8,en;q=0.7',
                'Cache-Control' => 'no-cache',
                'Pragma' => 'no-cache',
                'Connection' => 'keep-alive',
                'Upgrade-Insecure-Requests' => '1',
            ],
        ];

        $proxyConfig = $this->buildProxyConfig();
        if ($proxyConfig !== null) {
            $clientConfig['proxy'] = $proxyConfig;
        }

        $this->userAgent = $this->pickUserAgent();
        $this->client = new Client($clientConfig);
    }

    /**
     * @throws GuzzleException
     */
    public function searchByName(string $search, int $limit = 20): array
    {
        if (mb_strlen(trim($search)) < 2) {
            throw new Exception('Short search string');
        }

        $this->ensureLoggedIn();

        $apiParts = $this->searchPartsViaApi($search, $limit);
        if ($apiParts !== null) {
            return $apiParts;
        }

        $this->response = $this->requestSearch($search);

        if ($this->response->getStatusCode() !== 200) {
            return [
                'error' => 'HTTP ' . $this->response->getStatusCode(),
                'search' => $search,
                'body_start' => mb_substr((string)$this->response->getBody(), 0, 300),
            ];
        }

        return $this->parseSearchResultsToProducts($limit);
    }

    /**
     * @throws GuzzleException
     * @throws InvalidSelectorException
     */
    public function parseProductUrl(string $url): array
    {
        $this->ensureLoggedIn();

        $apiProduct = $this->parseProductUrlViaApi($url);
        if ($apiProduct !== null) {
            return $apiProduct;
        }

        $this->response = $this->requestWithRetry('GET', $url);

        if ($this->response->getStatusCode() !== 200) {
            return [
                'error' => 'HTTP ' . $this->response->getStatusCode(),
                'url' => $url,
                'body_start' => mb_substr((string)$this->response->getBody(), 0, 300),
            ];
        }

        $html = (string)$this->response->getBody();
        $parser = new CompelProductParser($html, $this->absUrl($url));
        return $parser();
    }

    /**
     * @throws GuzzleException
     */
    private function searchPartsViaApi(string $search, int $limit): ?array
    {
        $payload = [
            'q' => $search,
            'full' => true,
            'limit' => max(1, $limit),
        ];

        $json = $this->postApiJson('Search2/Load2', $payload);
        if (!is_array($json) || !isset($json['parts']) || !is_array($json['parts'])) {
            return null;
        }

        $out = [];
        $seen = [];
        foreach ($json['parts'] as $part) {
            if (!is_array($part)) {
                continue;
            }

            $mapped = $this->mapApiPartToProduct($part);
            $key = ($mapped['code'] ?? '') . '|' . ($mapped['producer'] ?? '');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $mapped;

            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * @throws GuzzleException
     */
    private function parseProductUrlViaApi(string $url): ?array
    {
        $rawPath = (string)parse_url($url, PHP_URL_PATH);
        if ($rawPath === '') {
            return null;
        }

        if (!preg_match('#/infosheet/([^/]+)/([^/?\#]+)#i', $rawPath, $m)) {
            return null;
        }

        $brand = trim(rawurldecode($m[1]));
        $pn = trim(rawurldecode($m[2]));
        if ($brand === '' || $pn === '') {
            return null;
        }

        $json = $this->postApiJson('Search2/Load2', [
            'q' => $pn,
            'full' => true,
            'limit' => 100,
        ]);

        if (!is_array($json) || !isset($json['parts']) || !is_array($json['parts'])) {
            return null;
        }

        foreach ($json['parts'] as $part) {
            if (!is_array($part)) {
                continue;
            }

            $partBrand = strtoupper(trim((string)($part['brand'] ?? '')));
            $partPn = strtoupper(str_replace(' ', '', (string)($part['pn'] ?? '')));
            $brandNorm = strtoupper(trim($brand));
            $pnNorm = strtoupper(str_replace(' ', '', $pn));

            if ($partBrand === $brandNorm && $partPn === $pnNorm) {
                return $this->mapApiPartToProduct($part);
            }
        }

        // Fallback: if exact brand match not found, return first exact PN.
        foreach ($json['parts'] as $part) {
            if (!is_array($part)) {
                continue;
            }
            $partPn = strtoupper(str_replace(' ', '', (string)($part['pn'] ?? '')));
            $pnNorm = strtoupper(str_replace(' ', '', $pn));
            if ($partPn === $pnNorm) {
                return $this->mapApiPartToProduct($part);
            }
        }

        return null;
    }

    private function mapApiPartToProduct(array $part): array
    {
        $pn = trim((string)($part['pn'] ?? ''));
        $brand = trim((string)($part['brand'] ?? ''));
        $title = trim((string)($part['title'] ?? ''));

        $multiple = (int)($part['mpq'] ?? 0);
        if ($multiple < 1) {
            $multiple = 1;
        }

        $quantities = [];
        $centreQnt = (int)($part['centreQnt'] ?? 0);
        if ($centreQnt > 0) {
            $quantities[] = [
                'quantity' => $centreQnt,
                'unit' => 'шт.',
                'reason' => 'Склад Compel',
            ];
        }

        $dmsQnt = (int)($part['dmsQnt'] ?? 0);
        if ($dmsQnt > 0) {
            $quantities[] = [
                'quantity' => $dmsQnt,
                'unit' => 'шт.',
                'reason' => 'ДМС',
            ];
        }

        $prices = [];
        $centrePrice = (float)($part['centrePrice'] ?? 0);
        if ($centrePrice > 0) {
            $prices[] = [
                'min' => max(1, (int)($part['centrePriceMoq'] ?? $multiple)),
                'price' => $centrePrice,
                'valute' => 'RUB',
                'source' => 'centre',
            ];
        }

        $dmsPrice = (float)($part['dmsPrice'] ?? 0);
        if ($dmsPrice > 0) {
            $prices[] = [
                'min' => max(1, (int)($part['dmsPriceMoq'] ?? $multiple)),
                'price' => $dmsPrice,
                'valute' => 'RUB',
                'source' => 'dms',
            ];
        }

        $documentsInfo = $this->fetchDocumentsForPart($part);
        $documents = $documentsInfo['documents'];
        $documentationUrl = $documentsInfo['documentation_url'];
        $pdfSearch = $documentsInfo['pdf_search'];

        return [
            'url' => $this->buildInfosheetUrl($brand, $pn),
            'code' => $pn !== '' ? $pn : null,
            'name' => $title !== '' ? $title : ($pn !== '' ? $pn : null),
            'producer' => $brand !== '' ? $brand : null,
            'multiple' => $multiple,
            'quantities' => $quantities,
            'prices' => $prices,
            'documentation_url' => $documentationUrl,
            'documents' => $documents,
            'characteristics' => [
                'region' => $part['region'] ?? null,
                'availability_level_sds' => $part['availability_level_sds'] ?? null,
                'dms_dlv' => $part['dmsDlv'] ?? null,
                'analogs_uri' => $part['analogsUri'] ?? null,
                'pdf_search' => $pdfSearch,
                'raw' => $part,
            ],
            'structured' => [],
        ];
    }

    /**
     * @throws GuzzleException
     */
    private function fetchDocumentsForPart(array $part): array
    {
        $pnid = trim((string)($part['pnid'] ?? ''));
        if ($pnid === '') {
            return [
                'documentation_url' => null,
                'documents' => [],
                'pdf_search' => null,
            ];
        }

        $data = $this->postApiJson('Infosheet/Data', ['pnid' => $pnid]);
        if (!is_array($data)) {
            return [
                'documentation_url' => null,
                'documents' => [],
                'pdf_search' => null,
            ];
        }

        $documents = [];
        $pdfs = $data['pdfs'] ?? [];
        if (is_array($pdfs)) {
            foreach ($pdfs as $pdf) {
                if (!is_array($pdf)) {
                    continue;
                }
                $file = trim((string)($pdf['file'] ?? ''));
                if ($file === '') {
                    continue;
                }

                $documents[] = [
                    'title' => trim((string)($pdf['title'] ?? '')),
                    'url' => $this->absUrl($file),
                    'size' => trim((string)($pdf['size'] ?? '')),
                    'pages' => (int)($pdf['pages'] ?? 0),
                    'date' => trim((string)($pdf['date'] ?? '')),
                    'note' => trim((string)($pdf['note'] ?? '')),
                ];
            }
        }

        $documentationUrl = $documents[0]['url'] ?? null;
        $pdfSearch = null;
        if (isset($data['pdfSearch']) && is_array($data['pdfSearch'])) {
            $link = trim((string)($data['pdfSearch']['link'] ?? ''));
            $title = trim((string)($data['pdfSearch']['title'] ?? ''));
            if ($link !== '') {
                $pdfSearch = [
                    'title' => $title,
                    'url' => $this->absUrl($link),
                ];
            }
        }

        return [
            'documentation_url' => $documentationUrl,
            'documents' => $documents,
            'pdf_search' => $pdfSearch,
        ];
    }

    private function buildInfosheetUrl(string $brand, string $pn): ?string
    {
        $brand = trim($brand);
        $pn = trim($pn);
        if ($brand === '' || $pn === '') {
            return null;
        }

        return $this->absUrl('/infosheet/' . rawurlencode($brand) . '/' . rawurlencode($pn));
    }

    /**
     * @throws GuzzleException
     */
    private function postApiJson(string $method, array $payload): ?array
    {
        $version = $this->resolveApiVersion();
        if ($version === null) {
            return null;
        }

        $path = '/api/' . $version . '/' . ltrim($method, '/');
        $resp = $this->requestWithRetry('POST', $path, [
            'headers' => [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ],
            'json' => $payload,
        ], false);

        if ($resp->getStatusCode() !== 200) {
            return null;
        }

        $json = json_decode((string)$resp->getBody(), true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($json)) {
            return null;
        }

        return $json;
    }

    /**
     * @throws GuzzleException
     */
    private function resolveApiVersion(): ?string
    {
        if ($this->apiVersion !== null && $this->apiVersion !== '') {
            return $this->apiVersion;
        }

        $configured = trim((string)($this->config['api-version'] ?? ''));
        if ($configured !== '') {
            $this->apiVersion = $configured;
            return $this->apiVersion;
        }

        $detected = $this->detectApiVersionFromAppShell();
        if ($detected !== null && $detected !== '') {
            $this->apiVersion = $detected;
            return $this->apiVersion;
        }

        $this->apiVersion = '20.1.164';
        return $this->apiVersion;
    }

    /**
     * @throws GuzzleException
     */
    private function requestSearch(string $search): Response
    {
        $template = trim((string)($this->config['search-url-template'] ?? ''));

        if ($template !== '') {
            $uri = sprintf($template, rawurlencode($search));
            return $this->requestWithRetry('GET', $uri);
        }

        $searchPath = $this->config['search-path'] ?? '/search';
        $searchParam = $this->config['search-param'] ?? 'q';

        return $this->requestWithRetry('GET', $searchPath, [
            'query' => [$searchParam => $search],
        ]);
    }

    /**
     * @throws GuzzleException
     */
    private function ensureLoggedIn(): void
    {
        if ($this->isLoggedIn || !($this->config['sso']['enabled'] ?? true)) {
            return;
        }

        $sso = $this->config['sso'] ?? [];
        $username = trim((string)($sso['username'] ?? ''));
        $password = trim((string)($sso['password'] ?? ''));
        $entryPath = (string)($sso['entry-path'] ?? '/sso');

        if ($username === '' || $password === '') {
            throw new Exception('SSO credentials are not set. Use COMPEL_USERNAME and COMPEL_PASSWORD.');
        }

        $resp = null;
        $loginError = null;

        try {
            $resp = $this->loginViaOidc($username, $password);
        } catch (Exception $e) {
            $loginError = $e->getMessage();
        }

        if ($resp === null && (bool)($sso['allow-legacy-form-fallback'] ?? true)) {
            $resp = $this->requestWithRetry('GET', $entryPath, [], false);
            $resp = $this->autoSubmitLoginForms($resp, $username, $password);
        }

        if ($resp === null) {
            throw new Exception('SSO login failed' . ($loginError !== null ? ': ' . $loginError : '.'));
        }

        if ($resp->getStatusCode() >= 400) {
            throw new Exception('SSO login failed, HTTP ' . $resp->getStatusCode());
        }

        if (!$this->isApiAuthenticated()) {
            throw new Exception('SSO login did not establish an authenticated API session.');
        }

        $this->isLoggedIn = true;
    }

    /**
     * @throws GuzzleException
     */
    private function loginViaOidc(string $username, string $password): Response
    {
        $settings = $this->fetchSsoSettings();
        $authUrl = $this->buildOidcAuthorizeUrl($settings);

        $resp = $this->requestWithRetry('GET', $authUrl, [], false);
        $resp = $this->autoSubmitLoginForms($resp, $username, $password);

        return $resp;
    }

    /**
     * @throws GuzzleException
     */
    private function fetchSsoSettings(): array
    {
        $sso = $this->config['sso'] ?? [];

        $version = trim((string)($this->config['api-version'] ?? ''));
        $pathTemplate = trim((string)($sso['settings-path-template'] ?? '/api/%s/SSO/Settings'));
        $pathFixed = trim((string)($sso['settings-path'] ?? ''));

        $candidates = [];
        if ($pathFixed !== '') {
            $candidates[] = $pathFixed;
        }
        if ($version !== '') {
            $candidates[] = sprintf($pathTemplate, $version);
        }

        if (!$candidates) {
            $detectedVersion = $this->detectApiVersionFromAppShell();
            if ($detectedVersion !== null) {
                $candidates[] = sprintf($pathTemplate, $detectedVersion);
            }
        }

        // Legacy fallback: version observed on SDS if app-shell probing fails.
        if (!$candidates) {
            $candidates[] = sprintf($pathTemplate, '20.1.164');
        }

        foreach ($candidates as $path) {
            $resp = $this->requestWithRetry('POST', $path, [
                'headers' => [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'X-Requested-With' => 'XMLHttpRequest',
                ],
                'json' => [],
            ], false);

            if ($resp->getStatusCode() !== 200) {
                continue;
            }

            $decoded = json_decode((string)$resp->getBody(), true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                continue;
            }

            if (isset($decoded['sso_host'], $decoded['sso_realm'], $decoded['sso_form'], $decoded['sso_client'], $decoded['sso_endpoint'])) {
                return $decoded;
            }
        }

        throw new Exception('Could not load SSO settings from SDS API.');
    }

    private function buildOidcAuthorizeUrl(array $settings): string
    {
        $host = rtrim((string)($settings['sso_host'] ?? ''), '/');
        $realm = '/' . ltrim((string)($settings['sso_realm'] ?? ''), '/');
        $form = '/' . ltrim((string)($settings['sso_form'] ?? ''), '/');
        $clientId = (string)($settings['sso_client'] ?? '');
        $redirectUri = (string)($settings['sso_endpoint'] ?? '');

        if ($host === '' || $realm === '/' || $form === '/' || $clientId === '' || $redirectUri === '') {
            throw new Exception('Incomplete SSO settings for OIDC authorize URL.');
        }

        $query = [
            'client_id' => $clientId,
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
        ];

        $scope = trim((string)($this->config['sso']['scope'] ?? ''));
        if ($scope !== '') {
            $query['scope'] = $scope;
        }

        return $host . $realm . $form . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @throws GuzzleException
     */
    private function isApiAuthenticated(): bool
    {
        $sso = $this->config['sso'] ?? [];

        $version = trim((string)($this->config['api-version'] ?? ''));
        $pathTemplate = trim((string)($sso['auth-check-path-template'] ?? '/api/%s/SearchQuick/Load'));
        $pathFixed = trim((string)($sso['auth-check-path'] ?? ''));

        $candidates = [];
        if ($pathFixed !== '') {
            $candidates[] = $pathFixed;
        }
        if ($version !== '') {
            $candidates[] = sprintf($pathTemplate, $version);
        }
        if (!$candidates) {
            $detectedVersion = $this->detectApiVersionFromAppShell();
            if ($detectedVersion !== null) {
                $candidates[] = sprintf($pathTemplate, $detectedVersion);
            }
        }
        if (!$candidates) {
            $candidates[] = sprintf($pathTemplate, '20.1.164');
        }

        foreach ($candidates as $path) {
            $resp = $this->requestWithRetry('POST', $path, [
                'headers' => [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'X-Requested-With' => 'XMLHttpRequest',
                ],
                'json' => ['query' => 'stm32'],
            ], false);

            $status = $resp->getStatusCode();
            if ($status === 401 || $status === 403) {
                continue;
            }

            if ($status >= 200 && $status < 300) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws GuzzleException
     */
    private function detectApiVersionFromAppShell(): ?string
    {
        $resp = $this->requestWithRetry('GET', '/', [], false);
        if ($resp->getStatusCode() < 200 || $resp->getStatusCode() >= 400) {
            return null;
        }

        $html = (string)$resp->getBody();
        if ($html === '') {
            return null;
        }

        if (preg_match('/data-ver="([^"]+)"/i', $html, $m) && trim($m[1]) !== '') {
            return trim((string)$m[1]);
        }

        if (preg_match('#/assets/sds-main\\.js\\?v=([^"\'\s>]+)#i', $html, $m) && trim($m[1]) !== '') {
            return trim((string)$m[1]);
        }

        return null;
    }

    /**
     * @throws GuzzleException
     */
    private function autoSubmitLoginForms(Response $response, string $username, string $password): Response
    {
        $maxSteps = max(1, (int)($this->config['sso']['max-auto-post-steps'] ?? 6));
        $userField = (string)($this->config['sso']['username-field'] ?? 'username');
        $passField = (string)($this->config['sso']['password-field'] ?? 'password');
        $submitField = trim((string)($this->config['sso']['submit-field'] ?? ''));
        $submitValue = (string)($this->config['sso']['submit-value'] ?? '');
        $successPattern = (string)($this->config['sso']['success-url-pattern'] ?? '');

        $resp = $response;

        for ($step = 0; $step < $maxSteps; $step++) {
            $html = (string)$resp->getBody();
            if ($html === '') {
                return $resp;
            }

            $doc = new Document($html);
            $forms = $doc->find('form');
            if (!$forms) {
                if ($successPattern !== '' && preg_match($successPattern, $html)) {
                    return $resp;
                }
                return $resp;
            }

            $form = $forms[0];
            $action = trim((string)$form->attr('action'));
            if ($action !== '') {
                $action = html_entity_decode($action, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            $method = strtoupper(trim((string)$form->attr('method')));
            if ($method === '') {
                $method = 'POST';
            }

            $payload = [];
            $inputs = $form->find('input');
            if ($inputs) {
                foreach ($inputs as $input) {
                    $name = trim((string)$input->attr('name'));
                    if ($name === '') {
                        continue;
                    }
                    $payload[$name] = (string)$input->attr('value');
                }
            }

            $payload[$userField] = $username;
            $payload[$passField] = $password;

            if ($submitField !== '') {
                $payload[$submitField] = $submitValue;
            }

            $uri = $action !== '' ? $this->absUrl($action) : '/';
            $resp = $this->requestWithRetry($method, $uri, ['form_params' => $payload], false);
        }

        return $resp;
    }

    /**
     * @throws GuzzleException
     * @throws InvalidSelectorException
     */
    private function parseSearchResultsToProducts(int $limit): array
    {
        $html = (string)$this->response->getBody();
        $doc = new Document($html);
        $selectors = $this->config['product-link-selectors'] ?? ['a[href]'];

        $seen = [];
        $productUrls = [];

        foreach ($selectors as $selector) {
            $links = $doc->find($selector);
            if (!$links) {
                continue;
            }

            foreach ($links as $a) {
                $href = trim((string)$a->attr('href'));
                if ($href === '') {
                    continue;
                }

                $url = $this->normalizeProductUrl($href);
                if ($url === null || isset($seen[$url])) {
                    continue;
                }

                $seen[$url] = true;
                $productUrls[] = $url;

                if (count($productUrls) >= $limit) {
                    break 2;
                }
            }
        }

        $items = [];
        foreach ($productUrls as $url) {
            $items[] = $this->parseProductUrl($url);
            usleep((int)($this->config['ttl'] ?? 250000));
        }

        return $items;
    }

    /**
     * @throws GuzzleException
     */
    private function requestWithRetry(string $method, string $uri, array $options = [], bool $delay = true): Response
    {
        $maxRetries = max(0, (int)($this->config['max-retries'] ?? 3));
        $backoffMs = max(100, (int)($this->config['retry-backoff-ms'] ?? 600));
        $attempt = 0;

        do {
            $requestOptions = $options;
            $headers = $requestOptions['headers'] ?? [];
            $headers['User-Agent'] = $this->userAgent;
            $requestOptions['headers'] = $headers;

            if ($delay) {
                $this->randomDelay();
            }

            $response = $this->client->request($method, $uri, $requestOptions);
            $status = $response->getStatusCode();

            if (!$this->isRetryableStatus($status) || $attempt >= $maxRetries) {
                return $response;
            }

            usleep((int)(($backoffMs * ($attempt + 1)) * 1000));
            $attempt++;
        } while (true);
    }

    private function normalizeProductUrl(string $href): ?string
    {
        if (strpos($href, 'javascript:') === 0 || strpos($href, '#') === 0) {
            return null;
        }

        $url = $this->absUrl($href);
        if ($url === '') {
            return null;
        }

        $hashPos = strpos($url, '#');
        if ($hashPos !== false) {
            $url = substr($url, 0, $hashPos);
        }

        return $url;
    }

    private function absUrl(string $url): string
    {
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }

        $base = rtrim((string)($this->config['base-uri'] ?? ''), '/');
        if ($base === '') {
            return $url;
        }

        if (strpos($url, '//') === 0) {
            $parts = parse_url($base);
            $scheme = $parts['scheme'] ?? 'https';
            return $scheme . ':' . $url;
        }

        if ($url === '') {
            return $base . '/';
        }

        if ($url[0] === '/') {
            return $base . $url;
        }

        return $base . '/' . $url;
    }

    private function buildProxyConfig()
    {
        if ((bool)($this->config['disable-proxy'] ?? false)) {
            return null;
        }

        $proxy = $this->config['proxy'] ?? null;
        if (!is_array($proxy)) {
            return null;
        }

        $normalized = [];
        foreach (['http', 'https', 'no'] as $key) {
            $value = trim((string)($proxy[$key] ?? ''));
            if ($value !== '') {
                $normalized[$key] = $value;
            }
        }

        return $normalized ?: null;
    }

    private function pickUserAgent(): string
    {
        $ua = $this->config['user-agents'] ?? [];
        if (!is_array($ua) || !$ua) {
            return 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/134.0.0.0 Safari/537.36';
        }

        $idx = random_int(0, count($ua) - 1);
        return (string)$ua[$idx];
    }

    private function randomDelay(): void
    {
        $min = (int)($this->config['request-delay-us-min'] ?? 150000);
        $max = (int)($this->config['request-delay-us-max'] ?? 500000);

        if ($min < 0) {
            $min = 0;
        }
        if ($max < $min) {
            $max = $min;
        }

        usleep(random_int($min, $max));
    }

    private function isRetryableStatus(int $status): bool
    {
        return in_array($status, [403, 408, 425, 429, 500, 502, 503, 504], true);
    }
}
