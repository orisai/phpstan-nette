<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Multiplier;

interface MultiplierRowFactory
{

	public function create(): MultiplierRow;

	public function find(string $name): ?MultiplierRow;

	/**
	 * @return MultiplierRow
	 */
	public function annotated();

}
