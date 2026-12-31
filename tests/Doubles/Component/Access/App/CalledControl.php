<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class CalledControl extends Control
{

	public function run(callable $callback): void
	{
		$callback();
	}

	protected function createComponentForm(): Form
	{
		return new Form();
	}

}
