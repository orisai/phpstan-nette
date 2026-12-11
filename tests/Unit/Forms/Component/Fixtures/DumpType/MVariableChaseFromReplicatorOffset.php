<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MVariableChaseFromReplicatorOffset extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addDynamic('rep', static function (FormContainer $c): void {
			$c->addText('username');
		});

		$row = $form['rep'][0];
		dumpType($row['username']); // => Nette\ComponentModel\IComponent

		return $form;
	}

}
