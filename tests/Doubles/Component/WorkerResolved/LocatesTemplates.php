<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

use ReflectionClass;

trait LocatesTemplates
{

	/**
	 * @return list<string>
	 */
	public function templateFiles(): array
	{
		$reflection = new ReflectionClass($this);

		return [(string) $reflection->getFileName()];
	}

}
