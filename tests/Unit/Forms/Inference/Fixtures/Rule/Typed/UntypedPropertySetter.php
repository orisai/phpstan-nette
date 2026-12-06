<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;

final class UntypedPropertySetter extends Control
{

	private $holder;

	public function setHolder($holder): void
	{
		$this->holder = $holder;
	}

	public function drop(): void
	{
		unset($this->holder['form']);
	}

}
