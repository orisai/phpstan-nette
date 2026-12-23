<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

/** `[null => null] + $items` is an array shape with one listed key and any key of the items beside it */
final class ChoiceKeysBesideTheListedOnes extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addSelect('plain', 'Plain', [null => null] + $this->questions())->setRequired('Choose');
		$form->addSelect('optional', 'Optional', [null => null] + $this->questions());
		$form->addMultiSelect('multi', 'Multi', ['' => 'None'] + $this->questions())->setRequired('Choose');
		$container = $form->addContainer('box');
		$container->addSelect('question', 'Question', [null => null] + $this->questions())->setRequired('Choose');
		$form->addDynamic('questions', function (FormContainer $row): void {
			$row->addSelect('question', 'Question', [null => null] + $this->questions())->setRequired('Choose');
			$row->addMultiSelect('answers', 'Answer');
		});

		$form->onSuccess[] = function (AppForm $form): void {
			$values = $form->getValues('array');
			dumpType($values['plain']); // => ''|int
			dumpType($values['optional']); // => ''|int|null
			dumpType($values['multi']); // => non-empty-list<''|int>
			dumpType($values['box']); // => array{question: ''|int}
			foreach ($values['questions'] as $row) {
				dumpType($row); // => array{question: ''|int, answers: list<int|string>}
				dumpType((int) $row['question']); // => int
			}
		};

		return $form;
	}

	/**
	 * @return array<int, string>
	 */
	private function questions(): array
	{
		return [];
	}

}
