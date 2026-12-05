<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

trait RemovingTrait
{

	public function drop(string $name): void
	{
		$this->removeComponent($this->getComponent($name));
	}

}
