<?php declare(strict_types = 1);

use Nette\Forms\Form;
use function PHPStan\dumpType;

$form = new Form();
$form->addText('email');
include __DIR__ . (isset($_GET['x']) ? '/../parts/banner.html' : '/../parts/form-extra.php'); // include-targets: ../parts/banner.html ../parts/form-extra.php
dumpType($form->getValues('array'));
dumpType($form['nope']);
