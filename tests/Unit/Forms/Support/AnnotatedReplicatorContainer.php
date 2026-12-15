<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Support;

use Nette\Forms\Container;

/**
 * @orisai-nette-form-replicator 1
 */
final class AnnotatedReplicatorContainer extends Container
{

	/**
	 * @orisai-nette-form-replicator 2
	 */
	public function addOwnReplicator(): self
	{
		return $this;
	}

}
