<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Kdyby\Replicator\Container as Replicator;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm;

/**
 * A replicator tag declares the registration: no adds tag is asked for.
 */
final class UnannotatedRegistrarReplicator extends RawForm
{

	/** @orisai-nette-form-replicator 1 Kdyby\Replicator\Container */
	public function addRows(string $name, callable $factory): Replicator
	{
		return $this[$name] = new Replicator($factory);
	}

}
