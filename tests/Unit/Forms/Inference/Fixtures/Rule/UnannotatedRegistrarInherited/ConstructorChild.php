<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UnannotatedRegistrarInherited;

/**
 * A constructor overrides none: the parent's tag does not reach it.
 */
final class ConstructorChild extends ConstructorBase
{

	public function __construct(string $name)
	{
		parent::__construct('base');
		$this->addText($name);
	}

}
