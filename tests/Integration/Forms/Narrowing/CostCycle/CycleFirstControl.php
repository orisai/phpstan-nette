<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\CostCycle;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

/** The builder reads a field of the other control's form, whose builder reads this one's: a cycle of two questions. */
final class CycleFirstControl extends Control
{

	private CycleSecondControl $other;

	public function __construct(CycleSecondControl $other)
	{
		$this->other = $other;
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addInteger('count');
		$form->addText('copy')->setDefaultValue($this->other['form']['count']->getValue());
		$form->onSuccess[] = static function (Form $form): void {
			$form->getValues();
		};

		return $form;
	}

}
