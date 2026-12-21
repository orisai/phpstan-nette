<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\ExternalFormTweaker;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

/**
 * Calls a builder hands its form to, each followed by the trace:
 *
 * - $this->tweaker: a receiver that is not $this, whose add is in the shape.
 * - openHelper(): adds a control and calls a method the form does not declare, which opens the shape.
 * - removes()/unsets()/disables(): take the control away from the values.
 */
final class MUnfollowableCalleeKeepsShapeOpen extends Control
{

	private ExternalFormTweaker $tweaker;

	public function __construct(ExternalFormTweaker $tweaker)
	{
		$this->tweaker = $tweaker;
	}

	protected function createComponentForeignReceiver(): AppForm
	{
		$form = new AppForm();
		$form->addText('known');
		$this->tweaker->tweak($form);

		return $form;
	}

	protected function createComponentOpenCallee(): AppForm
	{
		$form = new AppForm();
		$form->addText('known');
		$this->openHelper($form);

		return $form;
	}

	protected function createComponentRemovingCallee(): AppForm
	{
		$form = new AppForm();
		$form->addText('known');
		$this->removes($form);

		return $form;
	}

	protected function createComponentUnsettingCallee(): AppForm
	{
		$form = new AppForm();
		$form->addText('known');
		$this->unsets($form);

		return $form;
	}

	protected function createComponentDisablingCallee(): AppForm
	{
		$form = new AppForm();
		$form->addText('known');
		$this->disables($form);

		return $form;
	}

	private function openHelper(AppForm $form): void
	{
		$form->addText('fromHelper');
		$form->magicExtensionThing(); // @phpstan-ignore method.notFound (a method the form does not declare)
	}

	private function removes(AppForm $form): void
	{
		$form->removeComponent($form['known']);
	}

	private function unsets(AppForm $form): void
	{
		unset($form['known']);
	}

	private function disables(AppForm $form): void
	{
		$form->setDisabled();
	}

	public function go(): void
	{
		dumpType($this['foreignReceiver']->getValues(true)); // => array{known: string, fromTweaker: string}
		dumpType($this['openCallee']->getValues(true)); // => array{known: string, fromHelper: string, ...<string, mixed>}
		dumpType($this['removingCallee']->getValues(true)); // => array{}
		dumpType($this['unsettingCallee']->getValues(true)); // => array{}
		dumpType($this['disablingCallee']->getValues(true)); // => array{}
	}

}
