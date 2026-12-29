<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function assert;

class OrderControl extends Control
{

	/** @var array<callable> */
	public array $onSave = [];

	public function reload(): void
	{
		$this['form']->setDefaults([]);
		$this['form']['note']->setDisabled();
		$this['form']['note']->getValue();
		$this['form']->onSuccess[] = static function (): void {
		};
		unset($this['form']['note']);
	}

	public function getForm(): Form
	{
		$form = $this['form'];
		assert($form instanceof Form);

		return $form;
	}

	public function addColumn(string $name): void
	{
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('note');

		return $form;
	}

	protected function createComponentItems(): ItemsControl
	{
		return new ItemsControl();
	}

}
