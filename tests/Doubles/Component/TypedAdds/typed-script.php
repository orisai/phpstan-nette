<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorSheet;

include __DIR__ . '/typed-included.php';

$label = 'text';
$sheet = new VendorSheet();
$sheet->setValue($label);
$sheet->setValue($unknown);
$db->query($sql, $params);
