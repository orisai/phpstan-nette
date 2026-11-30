<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;
use function rand;

final class PresenceLeaf extends Control
{

}

final class GetComponentPresence extends Control
{

	public function __construct()
	{
		if (rand(0, 1) === 1) {
			$this->addComponent(new PresenceLeaf(), 'sometimes');
		}

		$this->addComponent(new PresenceLeaf(), 'always');
	}

	protected function createComponentMade(): PresenceLeaf
	{
		return new PresenceLeaf();
	}

	protected function createComponentOptional(): ?PresenceLeaf
	{
		return rand(0, 1) === 1 ? new PresenceLeaf() : null;
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('certain');
		if (rand(0, 1) === 1) {
			$form->addText('conditional');
		}

		return $form;
	}

	public function read(): void
	{
		dumpType($this->getComponent('made', false)); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\PresenceLeaf
		dumpType($this->getComponent('optional', false)); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\PresenceLeaf
		dumpType($this->getComponent('always', false)); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\PresenceLeaf
		dumpType($this->getComponent('sometimes', false)); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\PresenceLeaf|null
		dumpType($this->getComponent('unknown', false)); // => Nette\ComponentModel\IComponent|null
		dumpType($this['form']->getComponent('certain', false)); // => Nette\Forms\Controls\TextInput
		dumpType($this['form']->getComponent('conditional', false)); // => Nette\Forms\Controls\TextInput|null
		dumpType($this['form']->getComponent('absent', false)); // => Nette\ComponentModel\IComponent|null
		dumpType($this['form']->getComponent('certain')); // => Nette\Forms\Controls\TextInput
	}

}
