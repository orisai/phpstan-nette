<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\Testing\assertType;

final class LoopAddValues
{

	/**
	 * @param list<int> $items
	 */
	public function valuesBeforeTheAdd(array $items): void
	{
		$form = new AppForm();
		$form->addText('kept');
		foreach ($items as $item) {
			assertType('array{kept: string, a?: string}', $form->getValues(true));
			assertType('Nette\\Utils\\ArrayHash{kept: string, a: string|null}', $form->getValues());
			$form->addText('a');
		}
	}


	public function valuesOnSomePaths(bool $flag): void
	{
		$form = new AppForm();
		$form->addText('kept');
		if ($flag) {
			$form->addText('a');
		}

		assertType('Nette\\Utils\\ArrayHash{kept: string, a: string|null}', $form->getValues());
	}

}
