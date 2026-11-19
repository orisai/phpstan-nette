<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Forms\Container;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

/**
 * nette/component-model 3.1+: getComponentTree() lists every descendant, depth first.
 */
final class CmGetComponentTree extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('name');
		$address = $form->addContainer('address');
		$address->addCheckbox('primary');

		return $form;
	}

	public function go(Container $unknown): void
	{
		dumpType($this['form']->getComponentTree()); // => list<Nette\Forms\Controls\Checkbox|Nette\Forms\Controls\TextInput|Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{primary: bool}>
		dumpType($unknown->getComponentTree()); // => list<Nette\ComponentModel\IComponent>
	}

}
