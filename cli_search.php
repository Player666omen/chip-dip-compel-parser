<?php
error_reporting(E_ALL & ~E_DEPRECATED);

require __DIR__ . '/vendor/autoload.php';

use Last1971\ChipDipParser\ChipDipParser;

$parser = new ChipDipParser();

while (true) {
    $q = readline("Part number (empty to exit): ");
    $q = trim($q);
    if ($q === '') break;

    // ограничиваем кол-во товаров из выдачи (например 3)
    $result = $parser->searchByName($q, 3);

    print_r($result);
    echo PHP_EOL;
}