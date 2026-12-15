<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\ComponentModel\Container;

final class UncloningHolder extends Container
{

	public function __clone()
	{
	}

}
