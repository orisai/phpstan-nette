<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Closure;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

/**
 * The spellings an event-property store comes in.
 *
 * A handler the trace runs is fired after the builder as an arm the path may skip, so what it adds
 * is possibly present. A handler that only processes submitted values — nearly all of them — adds
 * nothing: processOnly's missing name is PROVEN absent. A name only a handler the trace does not
 * run may add (fromCallable, wholeList, fromProperty) reads as the component model's IComponent.
 */
final class MEventStoredCallbackSpellings extends Control
{

	/** @var callable(AppForm, mixed): void */
	private $storedHandler;

	/**
	 * @param callable(AppForm, mixed): void $storedHandler
	 */
	public function __construct(callable $storedHandler)
	{
		$this->storedHandler = $storedHandler;
	}

	protected function createComponentLiteralParam(): AppForm
	{
		$form = new AppForm();
		$form->addText('base');
		$form->onSuccess[] = static function (AppForm $f): void {
			$f->addText('viaParam');
		};

		return $form;
	}

	protected function createComponentCaptured(): AppForm
	{
		$form = new AppForm();
		$form->addText('base');
		$form->onSuccess[] = function () use ($form): void {
			$form->addText('viaCapture');
		};

		return $form;
	}

	protected function createComponentArrayCallable(): AppForm
	{
		$form = new AppForm();
		$form->addText('base');
		$form->onSuccess[] = [$this, 'registersOnForm'];

		return $form;
	}

	protected function createComponentFromCallable(): AppForm
	{
		$form = new AppForm();
		$form->addText('base');
		$form->onSuccess[] = Closure::fromCallable([$this, 'registersOnForm']);

		return $form;
	}

	protected function createComponentWholeList(): AppForm
	{
		$form = new AppForm();
		$form->addText('base');
		$form->onSuccess = [
			static function (AppForm $f): void {
				$f->addText('viaWholeList');
			},
		];

		return $form;
	}

	protected function createComponentOnControl(): AppForm
	{
		$form = new AppForm();
		$form->addText('base');
		$button = $form->addSubmit('send');
		$button->onClick[] = function () use ($form): void {
			$form->addText('viaButton');
		};

		return $form;
	}

	protected function createComponentProcessOnly(): AppForm
	{
		$form = new AppForm();
		$form->addText('base');
		$form->onSuccess[] = [$this, 'processesOnly'];

		return $form;
	}

	protected function createComponentFromProperty(): AppForm
	{
		$form = new AppForm();
		$form->addText('base');
		$form->onSuccess[] = $this->storedHandler;

		return $form;
	}

	public function registersOnForm(AppForm $f): void
	{
		$f->addText('viaHandler');
	}

	public function processesOnly(AppForm $f): void
	{
		$f->addError('not a registration');
	}

	public function go(): void
	{
		dumpType($this['literalParam']['viaParam']); // => Nette\Forms\Controls\TextInput
		dumpType($this['literalParam']['base']); // => Nette\Forms\Controls\TextInput
		dumpType($this['captured']['viaCapture']); // => Nette\Forms\Controls\TextInput
		dumpType($this['captured']->getValues()); // => Nette\Utils\ArrayHash{base: string, viaCapture: string|null}
		dumpType($this['arrayCallable']['viaHandler']); // => Nette\Forms\Controls\TextInput
		dumpType($this['fromCallable']['viaHandler']); // => Nette\ComponentModel\IComponent
		dumpType($this['wholeList']['viaWholeList']); // => Nette\ComponentModel\IComponent
		dumpType($this['onControl']['viaButton']); // => Nette\Forms\Controls\TextInput
		dumpType($this['onControl']->getValues()); // => Nette\Utils\ArrayHash{base: string, viaButton: string|null}
		dumpType($this['processOnly']['viaHandler']); // => *ERROR*
		dumpType($this['processOnly']->getValues()); // => Nette\Utils\ArrayHash{base: string}
		dumpType($this['fromProperty']['viaHandler']); // => Nette\ComponentModel\IComponent
	}

}
