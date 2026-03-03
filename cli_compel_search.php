<?php
error_reporting(E_ALL & ~E_DEPRECATED);

require __DIR__ . '/vendor/autoload.php';

use Last1971\ChipDipParser\CompelParser;

$parser = new CompelParser();

while (true) {
    $q = readline("Search component (empty to exit): ");
    $q = trim($q);
    if ($q === '') {
        break;
    }

    $limit = readline("Limit [5]: ");
    $limit = trim($limit);
    $limit = $limit === '' ? 5 : (int)$limit;
    if ($limit < 1) {
        $limit = 1;
    }

    try {
        $result = $parser->searchByName($q, $limit);

        echo json_encode(
            [
                'ok' => true,
                'query' => $q,
                'limit' => $limit,
                'source' => 'sds.compel.ru',
                'data' => $result,
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        echo PHP_EOL . PHP_EOL;
    } catch (Throwable $e) {
        echo json_encode(
            [
                'ok' => false,
                'query' => $q,
                'limit' => $limit,
                'source' => 'sds.compel.ru',
                'error' => $e->getMessage(),
                'hint' => 'Set COMPEL_USERNAME and COMPEL_PASSWORD in the same shell session before running CLI.',
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        echo PHP_EOL . PHP_EOL;
    }
}
