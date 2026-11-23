<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IContainer;

final class LazyReadChildren extends Control
{

	public ?IContainer $setParentFrom = null;

	protected function createComponentPlain(): Control
	{
		return new Control();
	}

	protected function createComponentAttaching(): Control
	{
		if ($this->setParentFrom !== null) {
			$this->setParent($this->setParentFrom, 'reader');
		}

		return new Control();
	}

	protected function createComponentAdopted(): Control
	{
		$this->setParent(new Control(), 'adopted');

		return new Control();
	}

}
