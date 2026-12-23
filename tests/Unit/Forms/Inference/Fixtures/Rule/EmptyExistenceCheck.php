<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

/** empty() runs offsetExists(), then offsetGet(), and a component is never falsy */
final class EmptyExistenceCheck extends Control
{

	public bool $flag = false;

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('a');
		$form->addText('gone');
		$form->addContainer('box')->addText('inner');
		if ($this->flag) {
			$form->addText('maybe');
		}

		return $form;
	}

	public function decided(): void
	{
		$held = empty($this['form']['a']);
		$negated = !empty($this['form']['box']['inner']);
		$never = empty($this['form']['nope']);
		$form = new AppForm();
		$form->addText('a');
		$local = empty($form['a']);
	}

	public function silent(Control $any, ?CoalesceExistenceCheckOwner $nullable, string $name): void
	{
		$maybe = empty($this['form']['maybe']);
		$computed = empty($this['form'][$name]);
		$undeclared = empty($any['form']['a']);
		$perhaps = empty($nullable['form']['a']);
		unset($this['form']['gone']);
		$removed = empty($this['form']['gone']);
		$overridden = new OverriddenReadForm();
		$overridden->addText('a');
		$given = empty($overridden['a']);
		$open = new AppForm();
		$open->addText($name);
		$unknown = empty($open['a']);
		$rows = new AppForm();
		$rows->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name');
		});
		$row = empty($rows['rows'][$name]);
	}

	/** A child found by empty() is held below it */
	public function guards(): void
	{
		if (!empty($this['form']['maybe'])) {
			$this['form']['maybe']->setRequired();
		}

		if (empty($this['form']['maybe'])) {
			return;
		}

		$this['form']['maybe']->setRequired();
	}

}
