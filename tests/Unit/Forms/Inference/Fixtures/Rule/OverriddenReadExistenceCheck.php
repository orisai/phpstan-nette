<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IComponent;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class OverriddenReadExistenceCheck extends Control
{

	/** `??` runs offsetGet() after offsetExists(), isset() of the last offset does not */
	public function ownRead(): void
	{
		$form = new OverriddenReadForm();
		$form->addText('a');
		$form->addContainer('c')->addText('b');
		$value = $form['a'] ?? null;
		$exists = isset($form['a']);
		$below = $form['c']['b'] ?? null;
		$checkedBelow = isset($form['c']['b']);
		$missing = $form['nope'] ?? null;
	}

	public function givenByAnOverride(): void
	{
		$value = $this['form']['a'] ?? null;
		$exists = isset($this['form']['a']);
	}

	/**
	 * @param string $name
	 */
	public function offsetGet($name): IComponent
	{
		return new AppForm();
	}

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('a');

		return $form;
	}

}
