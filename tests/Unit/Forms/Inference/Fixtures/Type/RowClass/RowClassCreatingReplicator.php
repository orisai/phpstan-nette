<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass;

use Kdyby\Replicator\Container as Replicator;

final class RowClassCreatingReplicator extends Replicator
{

	protected function createContainer(): RowClassRow
	{
		return new RowClassRow();
	}

}
