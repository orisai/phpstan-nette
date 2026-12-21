<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

interface ParameterReader
{

	public function read(Presenter $presenter): void;

}
