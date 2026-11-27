<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

/**
 * A lazy read on a form whose createComponent() is its own attaches what that body creates (the trace reads it, where
 * the old engine's in-file walk opens the form); the same read on a form following Nette's factory convention without
 * a factory for the name attaches nothing.
 */
final class MGenericFactoryLazyReadOpens extends Control
{

	public function go(): void
	{
		$generic = new MGenericFactoryLazyReadOpensForm();
		$generic->addText('a');
		$generic->getComponent('b', false);
		dumpType($generic->getValues('array')); // => array{a: string, b: string}

		$plain = new ApplicationForm();
		$plain->addText('a');
		$plain->getComponent('b', false);
		dumpType($plain->getValues('array')); // => array{a: string}
	}

}

final class MGenericFactoryLazyReadOpensForm extends ApplicationForm
{

	protected function createComponent(string $name): ?IComponent
	{
		return new TextInput($name);
	}

}
