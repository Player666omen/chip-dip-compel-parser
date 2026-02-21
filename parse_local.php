<?php
require __DIR__ . '/vendor/autoload.php';

use Last1971\ChipDipParser\ChipDipProductParser;

$html = file_get_contents(__DIR__ . '/page.html');

$parser = new ChipDipProductParser($html);
$data = $parser();          // <-- вот так вызывается

print_r($data);
