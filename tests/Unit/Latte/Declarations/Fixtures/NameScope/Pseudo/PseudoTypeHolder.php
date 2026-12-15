<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\NameScope\Pseudo;

use ArrayObject as Scalar;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\NameScope\{Imported\ImportedOption, SiblingOption as Sibling};
use function Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\NameScope\{helper};

final class PseudoTypeHolder
{

	/** @var Scalar<int, ImportedOption|Sibling>|Number|empty */
	public $value;

}
