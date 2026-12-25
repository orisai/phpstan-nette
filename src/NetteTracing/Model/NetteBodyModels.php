<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\Model;

use OriPhpstan\Trace\Model\BodyModels;
use function dirname;

/**
 * The library's own models of vendor bodies the trace would otherwise enter on every form.
 */
final class NetteBodyModels implements BodyModels
{

	public function modelFiles(): array
	{
		$models = dirname(__DIR__, 3) . '/models';

		return [
			'Kdyby\Replicator\Container' => $models . '/KdybyReplicatorContainer.php',
			'Nette\Application\UI\Multiplier' => $models . '/NetteApplicationMultiplier.php',
			'Nette\Forms\Controls\BaseControl' => $models . '/NetteFormsBaseControl.php',
		];
	}

}
