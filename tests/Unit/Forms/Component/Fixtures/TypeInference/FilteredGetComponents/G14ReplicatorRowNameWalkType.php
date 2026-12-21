<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\TypeInference\FilteredGetComponents;

use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Support\FmReplicatorOwnChildControl;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Support\FmReplicatorRowSubmitControl;
use function PHPStan\Testing\assertType;

/**
 * A name a replicator holds no own child under is a row Kdyby creates under it, read through the
 * ContainerModel walk channel a .latte uses; on nette/component-model 3 both spellings are
 * the row.
 */
final class G14ReplicatorRowNameWalkType
{

	public function ownChild(FmReplicatorOwnChildControl $control): void
	{
		assertType('Nette\Forms\Container{x: string}', $control['form']['outer']['rep-nope']);
		assertType('Nette\Forms\Container{x: string}', $control['form']['outer']['rep']['nope']);
	}

	public function rowSubmit(FmReplicatorRowSubmitControl $control): void
	{
		assertType('Nette\Forms\Container{x: string}', $control['form']['outer']['rep-removeNode']);
	}

}
