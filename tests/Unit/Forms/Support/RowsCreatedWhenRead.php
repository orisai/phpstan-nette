<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Support;

use Nette\Forms\Container;
use function assert;

/**
 * Creates the rows its parent only holds
 *
 * @orisai-nette-form-replicator 0
 */
final class RowsCreatedWhenRead extends RowsAddedAhead
{

	protected function createComponent(string $name): Container
	{
		$this->addRow($name);
		$row = $this->getComponents()[$name];
		assert($row instanceof Container);

		return $row;
	}

}
