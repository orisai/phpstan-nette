<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Form as UiForm;
use Nette\ComponentModel\IContainer;
use Nette\Forms\Controls\Button;

final class RemovesUnrelated
{

	public function otherForm(UiForm $form): void
	{
		$form->removeComponent($form['send']);
	}

	public function otherChild(Holding $holding, Button $button): void
	{
		$holding->removeComponent($button);
	}

	public function otherClass(Removing $removing): void
	{
		unset($removing['form']);
		$removing->offsetUnset('form');
	}

	/**
	 * @param array<string, int> $values
	 * @return array<string, int>
	 */
	public function array(array $values): array
	{
		unset($values['form']);

		return $values;
	}

	public function attach(UiForm $form, IContainer $parent): void
	{
		$form->setParent($parent, 'form');
	}

	public function knownName(Holding $holding): void
	{
		$method = 'getPresenter';
		$holding->$method();
	}

}
