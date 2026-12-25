<?php declare(strict_types = 1);

// The models of Nette\Application\UI\Multiplier (every supported nette/application) the trace runs in place of its bodies
// (BodyModels). Parsed, never loaded. Pinned against the package by NetteApplicationBodyModelTest.

namespace OriPhpstan\Nette\Models;

final class NetteApplicationMultiplier
{

	/** Keeps the factory as given, which the body makes a closure of. */
	public function __construct(callable $factory)
	{
		$this->factory = $factory;
	}

	protected function createComponent(string $name)
	{
		return ($this->factory)($name, $this);
	}

}
