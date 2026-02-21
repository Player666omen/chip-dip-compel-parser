<?php
require __DIR__ . '/../vendor/autoload.php';

use Last1971\ChipDipParser\ChipDipParser;

$parser = new ChipDipParser();

// Вставьте реальный код товара ChipDip (цифры)
print_r($parser->searchByCode('123456'));
