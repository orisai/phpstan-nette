<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\Testing\assertType;

final class ReplicatorRowKeys
{

	public function rowsNamedByDefaults(): void
	{
		$form = new ApplicationForm();
		$form->addDynamic('scale', static function (FormContainer $row): void {
			$row->addText('value');
		}, 0);
		$form->setDefaults(['scale' => ['red' => ['value' => 'x']]]);

		foreach ($form['scale']->getContainers() as $id => $row) {
			assertType('int|string', $id);
		}

		assertType('array<int|string, array{value: string}>', $form->getValues('array')['scale']);
	}

	public function rowsCreatedByCreateOne(): void
	{
		$form = new ApplicationForm();
		$form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('value');
		});
		$form['rows']->createOne();

		foreach ($form['rows']->getContainers() as $id => $row) {
			assertType('int|string', $id);
		}
	}

}
