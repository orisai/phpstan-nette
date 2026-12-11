<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Graph;

use PhpParser\Node\Stmt\Nop;

final class CountingNode extends Nop
{

	public int $walks = 0;

	public function getSubNodeNames(): array
	{
		$this->walks++;

		return parent::getSubNodeNames();
	}

}
