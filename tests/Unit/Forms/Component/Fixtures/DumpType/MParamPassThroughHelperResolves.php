<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class MParamPassThroughHelperResolves extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('passField');

		return $form;
	}

	public function trigger(): void
	{
		$this->outerHelper($this['form']);
	}

	private function outerHelper(AppForm $form): void
	{
		$this->innerHelper($form);
	}

	private function innerHelper(AppForm $form): void
	{
		dumpType($form['passField']); // => Nette\Forms\Controls\TextInput
	}

}
