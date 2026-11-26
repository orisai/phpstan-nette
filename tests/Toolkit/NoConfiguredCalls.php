<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use OriPhpstan\Nette\Support\ConfiguredCalls;

final class NoConfiguredCalls implements ConfiguredCalls
{

	public function methodNames(): array
	{
		return [];
	}

	public function digest(): string
	{
		return '';
	}

}
