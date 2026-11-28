<?php declare(strict_types = 1);

use Nette\Forms\Form;
use function PHPStan\dumpType;

$form = new Form();
$form->addText('email');
if (isset($_GET['part'])) {
	include __DIR__ . '/../parts/banner.html'; // include-targets: ../parts/banner.html
}

dumpType($form->getValues('array'));
dumpType($form['nope']);
