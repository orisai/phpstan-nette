<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class HelperFormParamResolves extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('x');

		return $form;
	}

	public function trigger(): void
	{
		$this->renderForm($this['form']);
	}

	private function renderForm(AppForm $form): void
	{
		dumpType($form['x']); // => Nette\Forms\Controls\TextInput
	}

}
