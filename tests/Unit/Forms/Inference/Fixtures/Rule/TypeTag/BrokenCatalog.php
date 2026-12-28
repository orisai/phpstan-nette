<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TypeTag;

interface BrokenCatalog
{

	/** @orisai-nette-form-read-type array<int */
	public function addButton(): void;

	/** @orisai-nette-form-write-type int */
	public function addWritten(): void;

}
