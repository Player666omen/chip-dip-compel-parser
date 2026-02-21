<?php
error_reporting(E_ALL & ~E_DEPRECATED);

require __DIR__ . '/vendor/autoload.php';

use Last1971\ChipDipParser\ChipDipParser;

$parser = new ChipDipParser();

$url = 'https://www.chipdip.ru/product/22mkf-x5r-10v-20-0603-grm188r61a226me15d-kondensator-murata-9000318419';
print_r($parser->parseProductUrl($url));
