<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Tracing\Includes\Fixtures\Classes;

use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class IncludingControl extends Control
{

	public function __construct()
	{
		$this->addComponent(new IncludedChild(), 'known');
		include __DIR__ . '/../parts/banner.html'; // include-targets: ../parts/banner.html
	}

	public function render(): void
	{
		dumpType($this['known']);
		dumpType($this['nope']);
	}

}
