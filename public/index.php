<?php
declare(strict_types=1);

// --- JSON only: запрещаем любые warnings/deprecated в ответ ---
ini_set('display_errors', '0');
ini_set('html_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED & ~E_NOTICE & ~E_WARNING);

// Глушим deprecations на уровне обработчика
set_error_handler(function (int $severity, string $message, string $file, int $line) {
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
        return true; // подавляем deprecated
    }
    return false;
});

// Буферизация — чтобы никакой мусор не попал в ответ
ob_start();

require __DIR__ . '/../vendor/autoload.php';

use Last1971\ChipDipParser\ChipDipParser;

header('Content-Type: application/json; charset=utf-8');

$q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 3;

if ($q === '') {
    http_response_code(400);
    ob_clean();
    echo json_encode(
        ['error' => 'Missing query param: q'],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

try {
    $parser = new ChipDipParser();
    $data = $parser->searchByName($q, $limit);

    http_response_code(200);
    ob_clean();
    echo json_encode(
        [
            'ok' => true,
            'query' => $q,
            'limit' => $limit,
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
