<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Inject\Fixtures;

use Nette\DI\Attributes\Inject;
use stdClass;

final class ReadOnlyInjectService
{

	#[Inject]
	public readonly stdClass $readOnly;

}
