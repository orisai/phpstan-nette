<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Forms\Form;
use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

/**
 * A factory method folds components onto the form in a `foreach` over a literal name array
 * (`$form->addComponent(new X(), $name)`). The old engine's factory twin resolves the folded
 * components through the form's open tail (IComponent); the trace of the reading method follows the
 * factory and unrolls the loop, so each folded component is its class.
 */
class AddComponentFoldFactory_MFactoryAddComponentFold
{

	public function create(): Form
	{
		$form = new Form();

		foreach (['alpha', 'beta'] as $name) {
			$form->addComponent(new TextInput(), $name);
		}

		return $form;
	}

}

final class MFactoryAddComponentFoldResolves extends Control
{

	private AddComponentFoldFactory_MFactoryAddComponentFold $factory;

	public function go(): void
	{
		$form = $this->factory->create();
		dumpType($form['alpha']); // => Nette\Forms\Controls\TextInput
		dumpType($form['beta']); // => Nette\Forms\Controls\TextInput
	}

}
