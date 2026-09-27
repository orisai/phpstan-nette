<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Forms\Form;
use function PHPStan\dumpType;

class AppForm extends Form
{

}

final class FormFactory_PlainFileFactoryForm
{

	public function createForNonApp(): AppForm
	{
		return new AppForm();
	}

}

$factory = new FormFactory_PlainFileFactoryForm();
$form = $factory->createForNonApp();
$form->addText('name');

dumpType($form['name']); // => Nette\Forms\Controls\TextInput
