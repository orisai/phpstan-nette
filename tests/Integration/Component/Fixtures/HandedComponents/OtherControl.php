<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Fixtures\HandedComponents;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function assert;

final class OtherControl extends Control
{

	use Adding;

	public function render(string $name): void
	{
		$form = $this[$name];
		assert($form instanceof Form);
		$this->fillShared($form);
	}

	protected function createComponentForm(): Form
	{
		return new Form();
	}

}
