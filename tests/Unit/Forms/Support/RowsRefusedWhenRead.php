<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Support;

use Nette\ComponentModel\IComponent;

/**
 * Creates some of the rows read
 *
 * @orisai-nette-form-replicator 0
 */
final class RowsRefusedWhenRead extends RowsAddedAhead
{

	protected function createComponent(string $name): ?IComponent
	{
		if ($name !== '9') {
			$this->addRow($name);
		}

		return null;
	}

}
