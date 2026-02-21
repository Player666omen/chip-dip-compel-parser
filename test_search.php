<?php
error_reporting(E_ALL & ~E_DEPRECATED);

require __DIR__ . '/vendor/autoload.php';

use Last1971\ChipDipParser\ChipDipParser;

$parser = new ChipDipParser();

print_r($parser->searchByName('GRM1885C2A471JA01J', 5)); // limit=5
