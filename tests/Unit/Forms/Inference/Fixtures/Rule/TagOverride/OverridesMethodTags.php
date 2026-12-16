<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride;

use Kdyby\Replicator\Container as Replicator;

final class OverridesMethodTags extends MethodTags
{

	/** @orisai-nette-form-modifier nullable */
	public function strict(): self
	{
		return $this;
	}

	/** @orisai-nette-form-modifier required */
	public function loose(): self
	{
		return $this;
	}

	/** @orisai-nette-form-read-by-arg plain=int */
	public function setMode(string $mode): self
	{
		return $this;
	}

	/** @orisai-nette-form-read-by-arg plain=int; *=bool */
	public function setFormat(string $format): self
	{
		return $this;
	}

	/** @orisai-nette-form-replicator 1 Kdyby\Replicator\Container */
	public function addRows(string $name, callable $factory): Replicator
	{
		return new Replicator($factory);
	}

	/** @orisai-nette-form-replicator 2 */
	public function addCopies(string $name, callable $factory, int $copies = 0): Replicator
	{
		return new Replicator($factory, $copies);
	}

}
