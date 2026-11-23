<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Nette\Forms\Controls\Checkbox;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\Testing\assertType;

/**
 * A NON-CONSTANT offset on a shaped receiver is the component model's IComponent, never the union of the children the
 * shape holds: shapes are treated as closed, while at runtime another package may have added the child read, of any
 * type (design ruling of 2026-11-23). The same holds on the component-tree channel (DynamicOffsetIsIComponent,
 * MDynamicOffsetIsIComponent). An instanceof narrows it.
 */
final class DynamicOffset
{

	public function slotsUnion(string $name): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->addCheckbox('b');

		assertType('Nette\ComponentModel\IComponent', $form[$name]);
		assertType('Nette\ComponentModel\IComponent', $form->getComponent($name));
		assertType('Nette\ComponentModel\IComponent|null', $form->getComponent($name, false));
		assertType('Nette\ComponentModel\IComponent', $form->offsetGet($name));
		if ($form[$name] instanceof Checkbox) {
			assertType('Nette\Forms\Controls\Checkbox', $form[$name]);
		}
	}

	public function slotAndContainerUnion(string $name): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$inner = $form->addContainer('c');
		$inner->addText('z');

		assertType('Nette\ComponentModel\IComponent', $form[$name]);
		assertType('Nette\ComponentModel\IComponent', $inner[$name]);
	}

	public function childlessShape(string $name): void
	{
		$form = new ApplicationForm();

		assertType('Nette\ComponentModel\IComponent', $form[$name]);
	}

}
