<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BaseFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function array_key_exists;
use function PHPStan\dumpType;

// A control's value read again under a condition on it keeps the narrowing the condition gives, in a replicator's row
// factory reading the other rows and in the builder.

final class MValueNarrowedByCondition extends BaseFormControl
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$settings = $form->addContainer('settings');
		$settings->addDynamic(
			'attachment',
			function (FormContainer $container) use ($form): void {
				$question = $container->addSelect('question')
					->setRequired('Choose a question')
					->setPrompt('-');
				$items = $this->options();
				foreach ($form['settings']['attachment']->getContainers() as $other) {
					dumpType($other['question']->getValue()); // => int|string|null
					if ((bool) $other['question']->getValue() && array_key_exists($other['question']->getValue(), $items)) {
						dumpType($other['question']->getValue()); // => int<min, -1>|int<1, max>|non-falsy-string
						unset($items[$other['question']->getValue()]);
					}
				}

				$question->setItems($items);
			},
			0,
		);
		$form->addSelect('top', null, ['a' => 'A', 'b' => 'B']);
		dumpType($form['top']->getValue()); // => 'a'|'b'|null
		if ($form['top']->getValue() !== null) {
			dumpType($form['top']->getValue()); // => 'a'|'b'
		}

		return $form;
	}

	/**
	 * @return array<int|string, string>
	 */
	private function options(): array
	{
		return [];
	}

}
