<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('html_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED & ~E_NOTICE & ~E_WARNING);

set_error_handler(function (int $severity) {
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
        return true;
    }
    return false;
});

ob_start();

require __DIR__ . '/../../vendor/autoload.php';

use Last1971\ChipDipParser\CompelParser;
use Last1971\ChipDipParser\ChipDipParser;

header('Content-Type: application/json; charset=utf-8');

$q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 5;

if ($q === '') {
    http_response_code(400);
    ob_clean();
    echo json_encode(
        ['ok' => false, 'error' => 'Missing query param: q'],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

if ($limit < 1) {
    $limit = 1;
}
if ($limit > 100) {
    $limit = 100;
}

$provider = strtolower(trim((string)(getenv('SEARCH_PROVIDER') ?: 'chipdip')));

try {
    if ($provider === 'compel') {
        $parser = new CompelParser();
        $source = 'sds.compel.ru';
    } else {
        $parser = new ChipDipParser();
        $source = 'www.chipdip.ru';
    }

    $data = $parser->searchByName($q, $limit);

    http_response_code(200);
    ob_clean();
    echo json_encode(
        [
            'ok' => true,
            'query' => $q,
            'limit' => $limit,
            'source' => $source,
            'data' => $data,
        ],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    ob_clean();
    echo json_encode(
        [
            'ok' => false,
            'error' => $e->getMessage(),
        ],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}
