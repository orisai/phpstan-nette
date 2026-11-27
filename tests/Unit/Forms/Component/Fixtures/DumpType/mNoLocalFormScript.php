<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Support\MNoLocalFormFactory;
use function PHPStan\dumpType;

// A file-level script and a function of it building a form a factory creates, without a `new` form of their own.

function mNoLocalFormScriptBuild(MNoLocalFormFactory $factory): void
{
	$form = $factory->createForm();
	$form->addText('city');
	dumpType($form['city']); // => Nette\Forms\Controls\TextInput
	dumpType($form->getValues('array')); // => array{note: string, city: string}
}

$scriptForm = (new MNoLocalFormFactory())->createForm();
$scriptForm->addInteger('age');
dumpType($scriptForm['age']); // => Nette\Forms\Controls\TextInput
dumpType($scriptForm->getValues('array')); // => array{note: string, age: int|string|null}
