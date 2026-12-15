<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

/**
 * A getComponent() without a name, a path read of a form another method adds to, and an arrow function's own form
 * parameter shadowing the local form.
 */
final class ReadJudgeEdges extends Control
{

	public function withoutAName(): void
	{
		$this['form']->getComponent();
	}

	public function addsLater(): void
	{
		$this['form']['box']->addText('late');
	}

	public function pathRead(): void
	{
		$this['form']->getComponent('box-nope');
		$this['form']['box-nope'];
	}

	public function shadowed(): void
	{
		$form = new Form();
		$form->addText('a');
		$read = fn (Form $form) => $form['nope'];
		$captured = fn () => $form['nope'];
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addContainer('box')->addText('kept');

		return $form;
	}

}
