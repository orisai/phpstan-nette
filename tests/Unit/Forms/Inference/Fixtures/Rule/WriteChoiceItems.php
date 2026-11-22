<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

final class WriteChoiceItems
{

	/**
	 * @param array<int, string> $dynamic
	 */
	public function writes(array $dynamic, bool $flag): void
	{
		$form = new ApplicationForm();
		$form->addSelect('checked', null, ['a' => 'A']);
		$form->addSelect('free', null, ['a' => 'A'])->checkDefaultValue(false);
		$maybe = $form->addSelect('maybe', null, ['a' => 'A']);
		if ($flag) {
			$maybe->checkDefaultValue(false);
		}

		$form->addSelect('dynamic', null, $dynamic);
		$form->addSelect('partial', null, ['a' => 'A'] + $dynamic);
		$form['checked']->setDefaultValue('zz');
		$form['free']->setDefaultValue('zz');
		$form['maybe']->setDefaultValue('zz');
		$form['dynamic']->setDefaultValue('zz');
		$form['partial']->setDefaultValue('zz');
	}

}
