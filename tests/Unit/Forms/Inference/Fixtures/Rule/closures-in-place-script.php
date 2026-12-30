<?php declare(strict_types = 1);

use Nette\Forms\Form;

$scriptForm = new Form();
array_map(static function () use ($scriptForm): void {
	$scriptForm['a'];
}, [1]);
$scriptForm->addText('a');
