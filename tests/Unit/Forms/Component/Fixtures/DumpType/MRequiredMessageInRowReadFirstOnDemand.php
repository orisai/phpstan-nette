<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;
use function Tests\OriPhpstan\Nette\Doubles\Forms\t;

// Row controls made required with a message a translation function returns stay required in the success handler also
// when the first read of the form is one PHPStan types on demand.

final class MRequiredMessageInRowReadFirstOnDemand extends Control
{

	public function go(): void
	{
		dumpType($this['form']['rows']); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{name: string, kind: 1|2|null, tags: list<1|2>}>
	}

	public function onSuccess(Form $form): void
	{
		dumpType($form->getValues('array')); // => array{rows: array<int|string, array{name: non-empty-string, kind: 1|2, tags: non-empty-list<1|2>}>}
	}

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name')
				->setRequired(t('Fill in the name'));
			$row->addSelect('kind', t('Kind'), [1 => 'one', 2 => 'two'])
				->setPrompt(t('-- choose --'))
				->setRequired(t('Choose the kind'));
			$row->addMultiSelect('tags', t('Tags'), [1 => 'one', 2 => 'two'])
				->setRequired(t('Choose the tags'));
		});
		$form->onSuccess[] = [$this, 'onSuccess'];

		return $form;
	}

}
