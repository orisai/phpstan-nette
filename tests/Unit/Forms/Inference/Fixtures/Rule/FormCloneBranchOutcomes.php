<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class FormCloneBranchOutcomes extends Control
{

	public FormCloneSink $sink;

	public function parentGuard(bool $attach): void
	{
		$form = new UiForm();
		if ($attach) {
			$this['form'] = $form;
		}

		if ($form->getParent() === $this) {
			$copy = clone $this;
		}
	}

	public function parentGuardReversed(bool $attach): void
	{
		$form = new UiForm();
		if ($attach) {
			$this->addComponent($form, 'form');
		}

		if ($this === $form->getParent()) {
			$copy = clone $this;
		}
	}

	public function earlyReturn(): void
	{
		$form = new UiForm();
		$this->attachSometimes($form);
		if ($form->getParent() !== $this) {
			return;
		}

		$copy = clone $this;
	}

	public function conjunction(bool $attach, bool $copy): void
	{
		$form = new UiForm();
		if ($attach) {
			$this['form'] = $form;
		}

		if ($copy && $form->getParent() === $this) {
			$copied = clone $this;
		}
	}

	public function negated(bool $attach): void
	{
		$form = new UiForm();
		if ($attach) {
			$this['form'] = $form;
		}

		if (!($form->getParent() !== $this)) {
			$copy = clone $this;
		}
	}

	public function asserted(bool $attach): void
	{
		$form = new UiForm();
		if ($attach) {
			$this['form'] = $form;
		}

		assert($form->getParent() === $this);
		$copy = clone $this;
	}

	public function looselyCompared(bool $attach): void
	{
		$form = new UiForm();
		if ($attach) {
			$this['form'] = $form;
		}

		if ($form->getParent() == $this) {
			$copy = clone $this;
		}
	}

	public function otherParent(bool $attach, FormCloneHolding $other): void
	{
		$form = new UiForm();
		if ($attach) {
			$this['form'] = $form;
		}

		if ($form->getParent() === $other) {
			$copy = clone $this;
		}
	}

	public function notUnderIt(): void
	{
		$form = new UiForm();
		$this['form'] = $form;
		if ($form->getParent() !== $this) {
			$copy = clone $this;
		}
	}

	public function withoutParent(): void
	{
		$form = new UiForm();
		$this['form'] = $form;
		if ($form->getParent() === null) {
			$copy = clone $this;
		}
	}

	public function removedAfter(bool $attach): void
	{
		$form = new UiForm();
		if ($attach) {
			$this['form'] = $form;
		}

		if ($form->getParent() === $this) {
			$this->removeComponent($form);
			$copy = clone $this;
		}
	}

	public function unsetAfter(bool $attach): void
	{
		$form = new UiForm();
		if ($attach) {
			$this['form'] = $form;
		}

		if ($form->getParent() === $this) {
			unset($this['form']);
			$copy = clone $this;
		}
	}

	public function unsetOtherAfter(bool $attach): void
	{
		$form = new UiForm();
		$this['plain'] = new FormCloneHolding();
		if ($attach) {
			$this['form'] = $form;
		}

		if ($form->getParent() === $this) {
			unset($this['plain']);
			$copy = clone $this;
		}
	}

	public function detachedAfter(bool $attach): void
	{
		$form = new UiForm();
		if ($attach) {
			$this['form'] = $form;
		}

		if ($form->getParent() === $this) {
			$form->setParent(null);
			$copy = clone $this;
		}
	}

	public function containerEscapesAfter(bool $attach): void
	{
		$form = new UiForm();
		if ($attach) {
			$this['form'] = $form;
		}

		if ($form->getParent() === $this) {
			$this->sink->take($this);
			$copy = clone $this;
		}
	}

	public function formEscapesAfter(bool $attach): void
	{
		$form = new UiForm();
		if ($attach) {
			$this['form'] = $form;
		}

		if ($form->getParent() === $this) {
			$this->sink->take($form);
			$copy = clone $this;
		}
	}

	public function helperRemovesAfter(bool $attach): void
	{
		$form = new UiForm();
		if ($attach) {
			$this['form'] = $form;
		}

		if ($form->getParent() === $this) {
			$this->detach($form);
			$copy = clone $this;
		}
	}

	public function helperKeepsAfter(bool $attach): void
	{
		$form = new UiForm();
		if ($attach) {
			$this['form'] = $form;
		}

		if ($form->getParent() === $this) {
			$this->touch($form);
			$copy = clone $this;
		}
	}

	public function presentByIsset(bool $add): void
	{
		$holding = new FormCloneHolding();
		if ($add) {
			$holding['added'] = new UiForm();
		}

		if (isset($holding['added'])) {
			$copy = clone $holding;
		}
	}

	public function presentByRead(bool $add): void
	{
		$holding = new FormCloneHolding();
		if ($add) {
			$holding['added'] = new UiForm();
		}

		if ($holding->getComponent('added', false) !== null) {
			$copy = clone $holding;
		}
	}

	public function presentOnAnOpenContainer(bool $add): void
	{
		if ($add) {
			$this['added'] = new UiForm();
		}

		if (isset($this['added'])) {
			$copy = clone $this;
		}
	}

	public function absentByIsset(bool $add): void
	{
		$holding = new FormCloneHolding();
		if ($add) {
			$holding['added'] = new UiForm();
		}

		if (!isset($holding['added'])) {
			$copy = clone $holding;
		}
	}

	public function presentThenUnset(bool $add): void
	{
		$holding = new FormCloneHolding();
		if ($add) {
			$holding['added'] = new UiForm();
		}

		if (isset($holding['added'])) {
			unset($holding['added']);
			$copy = clone $holding;
		}
	}

	private function attachSometimes(UiForm $form): void
	{
		if ($this->sink->ready()) {
			$this['form'] = $form;
		}
	}

	private function detach(UiForm $form): void
	{
		$this->removeComponent($form);
	}

	private function touch(UiForm $form): void
	{
		$form->setAction('/');
	}

	protected function createComponentOther(): ?UiForm
	{
		return null;
	}

}

interface FormCloneSink
{

	public function take(object $value): void;

	public function ready(): bool;

}
