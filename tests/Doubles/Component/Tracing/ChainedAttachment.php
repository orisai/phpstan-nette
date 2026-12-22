<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IContainer;
use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;

/** The component model's fluent calls return the component they are called on. */
final class ChainedAttachment extends Control
{

	public function aParentSetInAChain(): void
	{
		$child = new Control();
		$child->setParent(null)->setParent($this);
		$child->getPresenter();
	}

	public function aParentRemovedInAChain(): void
	{
		$child = new Control();
		$child->setParent($this)->setParent(null);
		$child->getPresenter();
	}

	public function aSecondAddInAChain(): void
	{
		$container = new Control();
		$first = new Control();
		$second = new Control();
		$container->addComponent($first, 'first')->addComponent($second, 'second');
		$second->getPresenter();
	}

	public function aSecondAddToAFormsContainerInAChain(): void
	{
		$container = new Container();
		$second = new TextInput();
		$container->addComponent(new TextInput(), 'first')->addComponent($second, 'second');
		$second->getForm();
	}

	public function aSecondAddToThisInAChain(): void
	{
		$second = new Control();
		$this->addComponent(new Control(), 'first')->addComponent($second, 'second');
		$second->getPresenter();
	}

	public function aSecondAddToAnUnknownContainerInAChain(IContainer $container): void
	{
		$second = new Control();
		$container->addComponent(new Control(), 'first')->addComponent($second, 'second');
		$second->getPresenter();
	}

	public function theComponentReturnedIsRead(): void
	{
		$child = new Control();
		$child->setParent(null)->getPresenter();
	}

}
