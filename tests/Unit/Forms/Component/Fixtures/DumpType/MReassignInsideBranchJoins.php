<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MReassignInsideBranchJoins extends Control
{

	private bool $flag;

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('x');
		if ($this->flag) {
			$form = new AppForm();
			$form->addText('y');
		}

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{x: string|null, y: string|null}
	}

}
