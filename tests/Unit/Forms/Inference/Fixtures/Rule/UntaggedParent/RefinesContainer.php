<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UntaggedParent;

use Kdyby\Replicator\Container as Replicator;
use Nette\Forms\Container;

final class RefinesContainer extends PlainContainer implements Lockable
{

	/** @orisai-nette-form-disabler */
	public function freeze(): void
	{
	}

	/** @orisai-nette-form-replicator 1 Kdyby\Replicator\Container */
	public function addRows(string $name, callable $factory): Container
	{
		return new Replicator($factory);
	}

	/** @orisai-nette-form-replicator 1 Kdyby\Replicator\Container */
	public function addCopies(string $name, callable $factory): RowsContainer
	{
		return new RowsContainer();
	}

	/** @orisai-nette-form-disabler */
	public function lock(): void
	{
	}

}
