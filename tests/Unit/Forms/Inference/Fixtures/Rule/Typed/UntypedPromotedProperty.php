<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;

final class UntypedPromotedProperty extends Control
{

	public function __construct(private $holder)
	{
	}

	public function drop(): void
	{
		unset($this->holder['form']);
	}

}
