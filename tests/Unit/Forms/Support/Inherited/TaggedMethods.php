<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Support\Inherited;

use Kdyby\Replicator\Container as Replicator;
use Nette\Forms\Container;

class TaggedMethods extends Container
{

	/** @orisai-nette-form-disabler */
	public function disableAll(): void
	{
	}

	/** @orisai-nette-form-modifier nullable */
	public function makeNullable(): self
	{
		return $this;
	}

	/** @orisai-nette-form-read-by-arg plain=int; *=string */
	public function setMode(string $mode): self
	{
		return $this;
	}

	/** @orisai-nette-form-replicator 1 */
	public function addRows(string $name, callable $factory): Replicator
	{
		return new Replicator($factory);
	}

}
