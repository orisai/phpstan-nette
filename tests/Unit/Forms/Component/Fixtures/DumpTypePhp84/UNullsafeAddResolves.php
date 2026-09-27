<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypePhp84;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class UNullsafeAddResolves extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form?->addText('viaNullsafe')->setRequired();
		$form->addText('plain');

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{viaNullsafe: string|null, plain: string}
	}

}
