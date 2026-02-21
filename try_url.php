<?php
require __DIR__ . '/vendor/autoload.php';

use GuzzleHttp\Client;

$url = 'https://www.chipdip.ru/product/22mkf-x5r-10v-20-0603-grm188r61a226me15d-kondensator-murata-9000318419';

$client = new Client([
    'http_errors' => false,
    'allow_redirects' => true,
    'timeout' => 20,
    'headers' => [
        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
        'Accept-Language' => 'ru-RU,ru;q=0.9,en-US;q=0.8,en;q=0.7',
        'Referer' => 'https://www.chipdip.ru/',
        'Upgrade-Insecure-Requests' => '1',
    ],
]);

$res = $client->get($url);

echo "HTTP: " . $res->getStatusCode() . PHP_EOL;
$body = (string)$res->getBody();
echo "BODY_START:\n" . substr($body, 0, 400) . "\n";
file_put_contents(__DIR__ . '/page.html', $body);
echo "Saved to page.html\n";
