<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Kdyby\Replicator\Container as Replicator;
use LogicException;
use Nette\Application\UI\Form as UiForm;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Container;
use Nette\Forms\Form;
use Nette\InvalidStateException;
use Nette\NotImplementedException;
use stdClass;

final class FormCloneSubject
{

	/** @var Form|stdClass */
	private object $either;

	public function __construct()
	{
		$this->either = new stdClass();
	}

	public function forms(Form $form, UiForm $uiForm, Container $container, Replicator $replicator): void
	{
		$a = clone $form;
		$b = clone $uiForm;
		$c = clone $container;
		$d = clone $form['c'];
		$e = clone $replicator;
		$f = clone $this->either;
		$g = clone new stdClass();
	}

	public function component(IComponent $component, FormCloneHolding $holding, FormClonePlainControl $plain): void
	{
		$a = clone $component;
		$b = clone $holding;
		$c = clone $plain;
	}

	public function overrides(FormCloneOwnForm $own, FormCloneParentForm $parent, FormCloneInheritedOwnForm $inherited): void
	{
		$a = clone $own;
		$b = clone $parent;
		$c = clone $inherited;
	}

	public function caught(Form $form): void
	{
		try {
			$a = clone $form;
		} catch (NotImplementedException $e) {
		}

		try {
			$b = clone $form;
		} catch (LogicException $e) {
		}

		try {
			$c = clone $form;
		} catch (InvalidStateException $e) {
		}

		try {
			$run = static fn (): Form => clone $form;
		} catch (NotImplementedException $e) {
		}

		try {
		} catch (NotImplementedException $e) {
			$d = clone $form;
		}
	}

	public function emptyStatement(FormCloneEmptyStatementForm $form): void
	{
		$a = clone $form;
	}

}
