<?php declare(strict_types = 1);

use Nette\Forms\Form;
use function PHPStan\dumpType;

$form = new Form();
$form->addText('email');
include __DIR__ . '/../parts/banner.html'; // include-targets: ../parts/banner.html
require __DIR__ . '/../parts/counter.php'; // include-targets: ../parts/counter.php
dumpType($form['email']);
dumpType($form->getValues('array'));
dumpType($form['nope']);
