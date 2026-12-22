<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Application\UI\Control;

final class CountingControl extends Control
{

	public int $detached = 0;

	public function __construct()
	{
		$this->monitor(Control::class, null, function (): void {
			$this->detached++;
		});
	}

}
