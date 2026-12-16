<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class LaterAddsReadElsewhere extends Control
{

	/** @var list<callable(): void> */
	private array $deferred = [];

	protected function createComponentLater(): AppForm
	{
		$form = new AppForm();
		$this->later(static function () use ($form): void {
			$form->addText('viaLater');
		});

		return $form;
	}

	protected function createComponentHandled(): AppForm
	{
		$form = new AppForm();
		$form->onSuccess[] = [$this, 'addsOnSuccess'];

		return $form;
	}

	public function addsOnSuccess(AppForm $form): void
	{
		$form->addText('viaHandler');
	}

	/**
	 * @param-later-invoked-callable $callback
	 * @param callable(): void $callback
	 */
	private function later(callable $callback): void
	{
		$this->deferred[] = $callback;
	}

	public function runDeferred(): void
	{
		foreach ($this->deferred as $callback) {
			$callback();
		}
	}

	public function read(): void
	{
		$this['later']['viaLater']->getName();
		$this['handled']['viaHandler']->getName();
	}

}
