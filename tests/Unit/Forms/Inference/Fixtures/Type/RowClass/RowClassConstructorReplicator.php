<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass;

use Kdyby\Replicator\Container as Replicator;

final class RowClassConstructorReplicator extends Replicator
{

	/**
	 * @param callable(RowClassRow): void $factory
	 */
	public function __construct(callable $factory)
	{
		parent::__construct($factory);
	}

}
