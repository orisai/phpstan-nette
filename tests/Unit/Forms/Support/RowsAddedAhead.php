<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Support;

use Nette\Forms\Container;

/**
 * Adds its rows when told to: a name it does not hold is not created by a read
 *
 * @orisai-nette-form-replicator 0
 */
final class RowsAddedAhead extends Container
{

	/** @var callable(Container): void */
	private $factory;

	/**
	 * @param callable(Container): void $factory
	 */
	public function __construct(callable $factory)
	{
		$this->factory = $factory;
	}

	public function addRow(string $name): void
	{
		($this->factory)($this->addContainer($name));
	}

}
