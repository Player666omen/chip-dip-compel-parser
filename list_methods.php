<?php
require __DIR__ . '/vendor/autoload.php';

use Last1971\ChipDipParser\ChipDipProductParser;

$ref = new ReflectionClass(ChipDipProductParser::class);

echo "ChipDipProductParser methods:\n";
foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
    echo "- " . $m->getName() . "()\n";
}
