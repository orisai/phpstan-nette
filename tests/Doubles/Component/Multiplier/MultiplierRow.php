<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Multiplier;

use Nette\Application\UI\Control;

final class MultiplierRow extends Control
{

	protected function createComponentDetail(): Control
	{
		return new self();
	}

	public function setUp(): void
	{
	}

}
