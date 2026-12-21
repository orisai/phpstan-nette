<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UntaggedParent;

interface LoosensValue
{

	/** @orisai-nette-form-modifier nullable */
	public function loose(): self;

}
