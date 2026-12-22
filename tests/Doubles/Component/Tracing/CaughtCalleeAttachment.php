<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IContainer;
use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;
use RuntimeException;
use Throwable;

final class CaughtCalleeAttachment extends Control
{

	public bool $flag = false;

	/** What the callee does after the attach may throw, so the catch may see the component attached. */
	public function anAttachUndoneInTheCallee(): void
	{
		$input = new TextInput();
		try {
			$this->attachAndDetach(new Container(), $input);
		} catch (Throwable $e) {
			$input->getForm();
		}
	}

	public function anAttachUndoneTwoCalleesDeep(): void
	{
		$input = new TextInput();
		try {
			$this->through(new Container(), $input);
		} catch (RuntimeException $e) {
			$input->getForm();
		}
	}

	/** Past the try the paths of its body and of the catch join. */
	public function anAttachUndoneBeforeTheCodeAfterTheCatch(): void
	{
		$input = new TextInput();
		try {
			$this->attachAndDetach(new Container(), $input);
		} catch (Throwable $e) {
			$this->flag = true;
		}

		$input->getForm();
	}

	public function anAttachUndoneInAFinally(): void
	{
		$input = new TextInput();
		try {
			$this->attachAndDetach(new Container(), $input);
		} finally {
			$input->getForm();
		}
	}

	public function anAttachUndoneInAClosure(): void
	{
		$input = new TextInput();
		$container = new Container();
		$attach = function (TextInput $component) use ($container): void {
			$this->attachAndDetach($container, $component);
		};
		try {
			$attach($input);
		} catch (Throwable $e) {
			$input->getForm();
		}
	}

	public function anAttachUndoneInAConstructor(): void
	{
		$input = new TextInput();
		try {
			new AttachesAndDetaches(new Container(), $input);
		} catch (Throwable $e) {
			$input->getForm();
		}
	}

	/** The callee attaches nothing. */
	public function aCalleeAttachingNothing(): void
	{
		$input = new TextInput();
		try {
			$this->label($input);
		} catch (Throwable $e) {
			$input->getForm();
		}
	}

	/** Without a try the callee returns only with the component detached. */
	public function anAttachUndoneWithNoTry(): void
	{
		$input = new TextInput();
		$this->attachAndDetach(new Container(), $input);
		$input->getForm();
	}

	private function through(IContainer $container, TextInput $input): void
	{
		try {
			$this->attachAndDetach($container, $input);
		} finally {
			$this->flag = false;
		}
	}

	private function attachAndDetach(IContainer $container, TextInput $input): void
	{
		$container->addComponent($input, 'input');
		$input->setRequired();
		$container->removeComponent($input);
	}

	private function label(TextInput $input): void
	{
		$input->setRequired();
	}

}
