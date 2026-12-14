<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\ClosedProjectExistence;

use Nette\Application\UI\Control;

/** No class extends it, so its constructor's helper is followed as written. */
class HelperControl extends Control
{

	public function __construct()
	{
		$this->build();
	}

	public function render(): void
	{
		$this['built']->getName();
		$this['nope']->getName();
	}

	protected function build(): void
	{
		if ($this->getName() === null) {
			$this['built'] = new LoneControl();
		}
	}

}
