<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Tracing\Includes\Fixtures\Classes;

use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class IncludingThisControl extends Control
{

	public function __construct()
	{
		$this->addComponent(new IncludedChild(), 'known');
		include __DIR__ . '/../parts/this-reader.php'; // include-targets: ../parts/this-reader.php
	}

	public function render(): void
	{
		dumpType($this['known']);
		dumpType($this['nope']);
	}

}
