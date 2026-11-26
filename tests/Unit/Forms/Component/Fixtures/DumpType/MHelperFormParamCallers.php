<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

/**
 * A method handed the form by calls on `$this`: a private one is given what its callers hand it, joined over them; one
 * that is not private may be called by code the analysis does not read with any form. The traced shapes say so
 * (FormShapeParityTest); the reads keep the old engine's answers, which claim more, until it is deleted.
 */
final class MHelperFormParamCallers extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('x');
		$form->addText('shared');

		return $form;
	}

	protected function createComponentOther(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addInteger('y');
		$form->addText('shared');

		return $form;
	}

	public function trigger(): void
	{
		$this->joined($this['form']);
		$this->joined($this['other']);
		$this->exposed($this['form']);
	}

	private function joined(ApplicationForm $form): void
	{
		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{x: string, shared: string, y: int|string|null}
	}

	public function exposed(ApplicationForm $form): void
	{
		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{x: string, shared: string}
	}

}
