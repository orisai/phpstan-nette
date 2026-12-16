<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UntaggedParent;

trait FreezesAll
{

	abstract public function freezeAll(): void;

}
