<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Presenter;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

final class SetValuesTyped extends Presenter
{

	public int $count = 1;

	/**
	 * @param array{count: int, size?: 'xl'} $shape
	 * @param array<string, mixed> $row
	 * @param array<string, string> $strings
	 */
	public function build(array $shape, array $row, array $strings, int $local): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('count');
		$form->addSelect('size', null, ['s' => 'S']);
		$form->setDefaults(['count' => 'x']);
		$form->setDefaults($shape);
		$form->setDefaults($row);
		$form->setDefaults(new MappedDtoInt());
		$form->setDefaults(['count' => $this->count]);
		$form->setDefaults(['count' => $local]);
		$form->setDefaults(['count' => $strings['a']]);

		return $form;
	}

	/**
	 * @param array<string, mixed> $row
	 */
	public function actionDefault(array $row): void
	{
		$this['form']->setDefaults($row);
	}

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('count');
		$form->addSelect('size', null, ['s' => 'S']);

		return $form;
	}

}
