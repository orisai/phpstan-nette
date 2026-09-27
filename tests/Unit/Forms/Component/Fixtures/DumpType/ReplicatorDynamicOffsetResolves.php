<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class ReplicatorDynamicOffsetResolves extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addDynamic('rep', static function (FormContainer $c): void {
			$c->addText('x');
		});

		return $form;
	}

	public function pick(int $i): void
	{
		dumpType($this['form']['rep'][$i]['x']); // => Nette\Forms\Controls\TextInput
	}

}
