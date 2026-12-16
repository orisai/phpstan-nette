<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride;

use Kdyby\Replicator\Container as Replicator;
use Nette\Forms\Controls\TextInput;

class MethodTags extends TextInput
{

	/** @orisai-nette-form-modifier required */
	public function strict(): self
	{
		return $this;
	}

	/** @orisai-nette-form-modifier nullable */
	public function loose(): self
	{
		return $this;
	}

	/** @orisai-nette-form-read-by-arg plain=int; *=string */
	public function setMode(string $mode): self
	{
		return $this;
	}

	/** @orisai-nette-form-read-by-arg plain=int|string */
	public function setFormat(string $format): self
	{
		return $this;
	}

	/** @orisai-nette-form-replicator 1 Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride\RowsReplicator */
	public function addRows(string $name, callable $factory): Replicator
	{
		return new RowsReplicator($factory);
	}

	/** @orisai-nette-form-replicator 1 */
	public function addCopies(string $name, callable $factory, int $copies = 0): Replicator
	{
		return new Replicator($factory, $copies);
	}

}
