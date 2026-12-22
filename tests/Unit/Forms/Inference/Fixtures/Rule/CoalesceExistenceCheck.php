<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class CoalesceExistenceCheck extends Control
{

	public bool $flag = false;

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('a');
		if ($this->flag) {
			$form->addText('maybe');
		}

		return $form;
	}

	public function read(CoalesceExistenceCheckOwner $owner): void
	{
		$own = $this['form']['nope'] ?? null;
		$bare = $owner['form']['nope'] ?? null;
		$form = new AppForm();
		$form->addText('a');
		$local = $form['nope'] ?? null;
		$held = $this['form']['a'] ?? null;
		$maybe = $this['form']['maybe'] ?? null;
		$inner = $owner['nope']['a'] ?? null;
	}

	/** The check of what the closed shape holds: every hop is held, the form by its factory */
	public function always(CoalesceExistenceCheckOwner $owner): void
	{
		$own = $this['form']['a'] ?? null;
		$bare = $owner['form']['a'] ?? null;
		$form = new AppForm();
		$form->addText('a');
		$local = $form['a'] ?? null;
		isset($this['form']['a']);
		isset($owner['form']['a'], $this['form']['maybe'], $form['a']);
	}

	public function openHolder(Control $any, ?CoalesceExistenceCheckOwner $nullable): void
	{
		$undeclared = $any['form']['a'] ?? null;
		$perhaps = $nullable['form']['a'] ?? null;
		$form = null;
		if ($this->flag) {
			$form = new AppForm();
			$form->addText('a');
		}

		isset($form['a']);
		$local = $form['a'] ?? null;
	}

}
