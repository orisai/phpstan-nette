<?php declare(strict_types = 1);

use Nette\Forms\Form;
use function PHPStan\dumpType;

$form = new Form();
$form->addText('email');
include __DIR__ . '/../parts/form-extra.php'; // include-targets: ../parts/form-extra.php
dumpType($form['email']);
dumpType($form->getValues('array'));
dumpType($form['nope']);
