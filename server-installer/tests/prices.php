<?php
declare(strict_types=1);
require __DIR__.'/../portal/lib/catalog.php';
foreach (file(__DIR__.'/../../app/src/test/resources/prices.tsv', FILE_IGNORE_NEW_LINES) as $line) {
    [$value,$expected] = explode("\t",$line);
    $amount = catalogMoney($value);
    $actual = $amount === null ? 'invalid' : (string)(int)str_replace('.','',$amount);
    if ($expected !== $actual) throw new RuntimeException("$value gave $actual instead of $expected");
}
if (catalogMoney('1.250,09','comma')!=='1250.09' || catalogMoney('10,50','dot')!==null) {
    throw new RuntimeException('Price notation settings');
}
echo "Shared price fixture passed.\n";
