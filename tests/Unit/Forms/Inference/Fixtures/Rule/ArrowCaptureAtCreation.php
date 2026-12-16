<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Forms\Form;

final class ArrowCaptureAtCreation extends Control
{

	public function arrow(): void
	{
		$first = new Form();
		$form = $first;
		$this->now(static fn () => $form->addText('b'), $form = new Form());
		$first['b'];
	}

	/**
	 * @param-immediately-invoked-callable $callback
	 */
	private function now(callable $callback, Form $unused): void
	{
		$callback();
	}

}
