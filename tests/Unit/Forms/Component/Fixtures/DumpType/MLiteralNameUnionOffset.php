<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

/**
 * An offset keyed by one of several literal names is one of those children; an unknown key is any component.
 */
final class MLiteralNameUnionOffset extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addCheckbox('first');
		$form->addCheckbox('second');
		$form->addText('note');

		foreach (['first', 'second'] as $name) {
			dumpType($form[$name]); // => Nette\Forms\Controls\Checkbox
		}

		return $form;
	}

	public function read(bool $flag): void
	{
		$name = $flag ? 'first' : 'second';
		dumpType($this['form'][$name]); // => Nette\Forms\Controls\Checkbox

		$form = $this['form'];
		dumpType($form[$name]); // => Nette\Forms\Controls\Checkbox

		$other = $flag ? 'first' : 'nope';
		dumpType($form[$other]); // => Nette\ComponentModel\IComponent
	}

}
