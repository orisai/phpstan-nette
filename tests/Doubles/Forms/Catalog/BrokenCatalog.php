<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\Catalog;

interface BrokenCatalog
{

	/** @orisai-nette-form-read-type array<int */
	public function addNoType(): void;

	/** @orisai-nette-form-write-type int */
	public function addWritten(): void;

}
