<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;

final class StringableAttacher
{

	private IContainer $parent;

	private IComponent $component;

	public function __construct(IContainer $parent, IComponent $component)
	{
		$this->parent = $parent;
		$this->component = $component;
	}

	public function __toString(): string
	{
		$this->parent->addComponent($this->component, 'stringified');

		return '';
	}

}
