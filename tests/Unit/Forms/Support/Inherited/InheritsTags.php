<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Support\Inherited;

use Kdyby\Replicator\Container as Replicator;

final class InheritsTags extends TaggedMethods implements DeclaresTags
{

	public function disableAll(): void
	{
	}

	public function disableFromInterface(): void
	{
	}

	public function makeNullable(): self
	{
		return $this;
	}

	public function makeRequired(): self
	{
		return $this;
	}

	public function setMode(string $mode): self
	{
		return $this;
	}

	public function addRows(string $name, callable $factory): Replicator
	{
		return new Replicator($factory);
	}

}
