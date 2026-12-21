<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass;

use Kdyby\Replicator\Container as Replicator;

final class RowClassNarrowedReplicator extends Replicator
{

	/** @var class-string<RowClassRow> */
	public $containerClass = RowClassRow::class;

}
