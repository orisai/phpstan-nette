<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MUnionSameControlBranchesResolves extends Control
{

	private bool $flag;

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		if ($this->flag) {
			$form->addText('field');
		} else {
			$form->addText('field');
		}

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']['field']); // => Nette\Forms\Controls\TextInput
	}

}
