<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass;

use Kdyby\Replicator\Container as Replicator;
use Nette\Forms\Form;

final class RowClassForm extends Form
{

	/**
	 * @param callable(RowClassRow): void $factory
	 */
	public function addDynamic(string $name, callable $factory): Replicator
	{
		return $this[$name] = new Replicator($factory);
	}

}
