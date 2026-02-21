<?php
error_reporting(E_ALL & ~E_DEPRECATED);

require __DIR__ . '/vendor/autoload.php';

use GuzzleHttp\Client;

$client = new Client([
    'base_uri' => 'https://www.chipdip.ru/',
    'http_errors' => false,
    'headers' => [
        'User-Agent' => 'Mozilla/5.0',
        'Accept-Language' => 'ru-RU,ru;q=0.9',
        'Referer' => 'https://www.chipdip.ru/',
    ],
]);

$res = $client->get('search', [
    'query' => ['searchtext' => 'GRM1885C2A471JA01J']
]);

echo "HTTP: ".$res->getStatusCode().PHP_EOL;

$html = (string)$res->getBody();
file_put_contents('search.html', $html);

echo substr($html, 0, 500);
