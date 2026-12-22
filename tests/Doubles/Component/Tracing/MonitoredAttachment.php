<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Application\UI\Control;
use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;

final class MonitoredAttachment extends Control
{

	public int $detached = 0;

	public function theDetachedCallbackMovesTheComponent(): void
	{
		$form = new Form();
		$other = new Form();
		$input = new TextInput();
		$form->addComponent($input, 'input');
		$input->monitor(Form::class, null, static function () use ($form, $other, $input): void {
			$form->removeComponent($input);
			$other->addComponent($input, 'input');
		});
		$form->removeComponent($input);
		$input->getForm();
	}

	public function anUnsetRunsTheCallback(): void
	{
		$form = new Form();
		$other = new Form();
		$input = new TextInput();
		$form->addComponent($input, 'input');
		$input->monitor(Form::class, null, static function () use ($form, $other, $input): void {
			$form->removeComponent($input);
			$other->addComponent($input, 'input');
		});
		unset($form['input']);
		$input->getForm();
	}

	public function settingNoParentRunsTheCallback(): void
	{
		$form = new Form();
		$other = new Form();
		$input = new TextInput();
		$form->addComponent($input, 'input');
		$input->monitor(Form::class, null, static function () use ($form, $other, $input): void {
			$form->removeComponent($input);
			$other->addComponent($input, 'input');
		});
		$input->setParent(null);
		$input->getForm();
	}

	public function theComponentsOwnMonitor(): void
	{
		$form = new Form();
		$input = new ReattachingInput(new Form());
		$form->addComponent($input, 'input');
		$form->removeComponent($input);
		$input->getForm();
	}

	public function aChildsCallbackMovesItsContainer(): void
	{
		$form = new Form();
		$other = new Form();
		$container = new Container();
		$form->addComponent($container, 'container');
		$input = $container->addText('input');
		$input->monitor(Form::class, null, static function () use ($form, $other, $container): void {
			$form->removeComponent($container);
			$other->addComponent($container, 'container');
		});
		$form->removeComponent($container);
		$container->getForm();
	}

	/** The callback changes nothing of the component. */
	public function aCallbackCounting(): void
	{
		$form = new Form();
		$input = new TextInput();
		$form->addComponent($input, 'input');
		$input->monitor(Form::class, null, function (): void {
			$this->detached++;
		});
		$form->removeComponent($input);
		$input->getForm();
	}

	public function anAttachedCallbackAlone(): void
	{
		$form = new Form();
		$input = new TextInput();
		$form->addComponent($input, 'input');
		$input->monitor(Form::class, function (): void {
			$this->detached--;
		});
		$form->removeComponent($input);
		$input->getForm();
	}

	/** @param callable(Form): void $callback */
	public function anUnknownCallback(callable $callback): void
	{
		$form = new Form();
		$input = new TextInput();
		$form->addComponent($input, 'input');
		$input->monitor(Form::class, null, $callback);
		$form->removeComponent($input);
		$input->getForm();
	}

	public function aMonitorNeverAttached(): void
	{
		$input = new TextInput();
		$input->monitor(Form::class, null, function (): void {
			$this->detached++;
		});
		$input->getForm();
	}

	public function noMonitor(): void
	{
		$form = new Form();
		$input = new TextInput();
		$form->addComponent($input, 'input');
		$form->removeComponent($input);
		$input->getForm();
	}

	/** A callback only observing the component it captures keeps it detached. */
	public function aCallbackReadingTheComponent(): void
	{
		$form = new Form();
		$input = new TextInput();
		$form->addComponent($input, 'input');
		$input->monitor(Form::class, null, static function () use ($input): void {
			$input->setOmitted();
		});
		$form->removeComponent($input);
		$input->getForm();
	}

	public function aMethodAsTheCallback(): void
	{
		$form = new Form();
		$input = new TextInput();
		$form->addComponent($input, 'input');
		$input->monitor(Form::class, null, [$this, 'count']);
		$form->removeComponent($input);
		$input->getForm();
	}

	/** A first-party control's own monitor, a UI component. */
	public function aControlsOwnMonitor(): void
	{
		$parent = new Control();
		$child = new CountingControl();
		$parent->addComponent($child, 'child');
		$parent->removeComponent($child);
		$child->getPresenter();
	}

	/** Removing a child leaves its container attached, whose callback does not run. */
	public function aRemovalFromAMonitoredContainer(): void
	{
		$form = new Form();
		$other = new Form();
		$container = new Container();
		$form->addComponent($container, 'container');
		$input = new TextInput();
		$container->addComponent($input, 'input');
		$container->monitor(Form::class, null, static function () use ($container, $other, $input): void {
			$container->removeComponent($input);
			$other->addComponent($input, 'input');
		});
		$container->removeComponent($input);
		$input->getForm();
	}

	/** The callback attaches another component, where it runs. */
	public function aCallbackAttachingAnother(): void
	{
		$form = new Form();
		$input = new TextInput();
		$another = new TextInput();
		$form->addComponent($input, 'input');
		$attach = static function () use ($form, $another): void {
			$form->addComponent($another, 'another');
		};
		$input->monitor(Form::class, null, $attach);
		$form->removeComponent($input);
		$input->getForm();
		$another->getForm();
	}

	/** What the callback calls may attach the component it is handed. */
	public function aCallbackHandingTheComponentOver(callable $unknown): void
	{
		$form = new Form();
		$input = new TextInput();
		$form->addComponent($input, 'input');
		$input->monitor(Form::class, null, static function () use ($unknown, $input): void {
			$unknown($input);
		});
		$form->removeComponent($input);
		$input->getForm();
	}

	/** Adding a control to a form lets it out of sight, so any call the callback makes may attach it. */
	public function aCallbackCallingAMethod(): void
	{
		$form = new Form();
		$input = new TextInput();
		$form->addComponent($input, 'input');
		$input->monitor(Form::class, null, function (): void {
			$this->count();
		});
		$form->removeComponent($input);
		$input->getForm();
	}

	public function aUiControlsCallbackCallingAMethod(): void
	{
		$parent = new Control();
		$child = new Control();
		$parent->addComponent($child, 'child');
		$child->monitor(Control::class, null, function (): void {
			$this->count();
		});
		$parent->removeComponent($child);
		$child->getPresenter();
	}

	/** What the callback attached stays attached where it ran. */
	public function anArrowFunctionPutsTheComponentBack(): void
	{
		$parent = new Control();
		$other = new Control();
		$child = new Control();
		$parent->addComponent($child, 'child');
		$child->monitor(Control::class, null, static fn () => $child->setParent(null)->setParent($other));
		$parent->removeComponent($child);
		$child->getPresenter();
	}

	/** @param array{class-string, null, callable(): void} $arguments */
	public function unpackedArguments(array $arguments): void
	{
		$parent = new Control();
		$child = new Control();
		$parent->addComponent($child, 'child');
		$child->monitor(...$arguments);
		$parent->removeComponent($child);
		$child->getPresenter();
	}

	public function anAncestorIsRemoved(): void
	{
		$parent = new Control();
		$other = new Control();
		$child = new Control();
		$inner = new Control();
		$parent->addComponent($child, 'child');
		$child->addComponent($inner, 'inner');
		$inner->monitor(Control::class, null, static function () use ($parent, $other, $child): void {
			$parent->removeComponent($child);
			$other->addComponent($child, 'child');
		});
		$parent->removeComponent($child);
		$child->getPresenter();
	}

	public function theContainerHoldsTheComponentPutBack(): void
	{
		$container = new Control();
		$child = new Control();
		$container->addComponent($child, 'child');
		$child->monitor(Control::class, null, static function () use ($container, $child): void {
			$container->removeComponent($child);
			$container->addComponent($child, 'child');
		});
		$container->removeComponent($child);
		$child->getPresenter();
	}

	public function count(): void
	{
		$this->detached++;
	}

}
