<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Forms\Form;

final class CaptureAtCreation extends Control
{

	public function byValue(): void
	{
		$first = new Form();
		$form = $first;
		$this->now(static function () use ($form): void {
			$form->addText('a');
		}, $form = new Form());
		$first['a'];
	}

	/**
	 * @param-immediately-invoked-callable $callback
	 */
	private function now(callable $callback, Form $unused): void
	{
		$callback();
	}

}
