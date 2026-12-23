<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Support;

use Kdyby\Replicator\Container;

/**
 * Says itself which rows exist
 *
 * @orisai-nette-form-replicator 0
 */
final class RowsCheckedByAnOverride extends Container
{

	/**
	 * @param string|int $name
	 */
	public function offsetExists($name): bool
	{
		return false;
	}

}
