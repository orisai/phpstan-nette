<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Fixtures\HandedComponents;

use Installed\Filling;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Container;
use function assert;

final class MoreControl extends Control
{

	private ?Form $last = null;

	public function render(string $name): void
	{
		$form = $this[$name];
		assert($form instanceof Form);
		fillByFunction($form);
		Filling::fill($form); // MoreControl installed one
		Filling::fill($this['form']);
		$this->assigned($name)->addText('got'); // MoreControl unnamed
		$this->asked($name)->addText('got'); // MoreControl unnamed
	}

	public function handleEach(): void
	{
		foreach ($this->getComponents() as $component) {
			if ($component instanceof Container) {
				Filling::fill($component); // MoreControl installed each
			}
		}
	}

	private function assigned(string $name): Form
	{
		return $this->last = $this[$name];
	}

	private function asked(string $name): Form
	{
		return $this->getComponent($name, false) ?? new Form();
	}

	protected function createComponentForm(): Form
	{
		return new Form();
	}

}
