<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class RemovedBeforeExistenceCheck extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('statement');
		$form->addText('unread');
		$form->addText('loop');
		$form->addText('method');
		$form->addText('handler');
		$form->addText('closure');
		$form->addContainer('box')->addText('inner');
		$form->addText('kept');
		$form->addText('bound');

		return $form;
	}

	public function byAStatement(): void
	{
		$before = $this['form']['statement'] ?? null;
		unset($this['form']['statement']);
		$after = $this['form']['statement'] ?? null;
		$other = $this['form']['kept'] ?? null;
	}

	public function byAnUnreadName(string $name): void
	{
		$rows = ['x' => 1, 'y' => 2];
		unset($rows[$name]);
		$unrelated = $this['form']['unread'] ?? null;
		$this['form']->offsetUnset($name);
		$after = $this['form']['unread'] ?? null;
	}

	public function inALoop(): void
	{
		for ($i = 0; $i < 2; $i++) {
			$held = $this['form']['loop'] ?? null;
			$this['form']->removeComponent($this['form']['loop']);
		}
	}

	public function actionRemove(): void
	{
		unset($this['form']['method']);
	}

	public function afterTheAction(): void
	{
		$method = $this['form']['method'] ?? null;
		$handler = $this['form']['handler'] ?? null;
	}

	public function handler(AppForm $form): void
	{
		unset($form['handler']);
	}

	public function inAClosure(): void
	{
		$check = function (): bool {
			return isset($this['form']['closure']);
		};
		unset($this['form']['closure']);
		$check();
	}

	public function aContainerOfIt(): void
	{
		unset($this['form']['box']);
		$inner = $this['form']['box']['inner'] ?? null;
	}

	public function aBoundForm(): void
	{
		$form = $this['form'];
		$before = isset($form['bound']);
		unset($form['bound']);
		$after = isset($form['bound']);
	}

	/** The trace holds the object at each statement: removed, then added again */
	public function ofTheBodysOwnForm(): void
	{
		$form = new AppForm();
		$form->addText('a');
		unset($form['a']);
		$gone = $form['a'] ?? null;
		$form->addText('a');
		$held = $form['a'] ?? null;
	}

}
