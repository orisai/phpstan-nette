<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Control;

final class ReadingControl extends Control
{

	public function handleGo(): void
	{
		$this->getParameter('token');
	}

	public function links(): void
	{
		$this->link('go', ['token' => 'a', 'other' => 'b']);
	}

}
