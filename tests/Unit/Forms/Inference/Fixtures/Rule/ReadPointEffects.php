<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

/**
 * @param-out Form $form
 */
function replacedForm(?Form &$form): void
{
	$form = new Form();
}

// An add proves a name at a later read only while the variable still holds the form it was made on: a closure
// capturing the variable by reference and called in between, a foreach, a destructuring or a reference rebinding it,
// a by-reference argument the callee writes, all replace the form (or may); a closure body's write, a form property,
// `unset()` of another variable, a by-value argument and `preg_match()`'s by-reference matches do not.
final class ReadPointEffects extends Control
{

	public bool $flag = false;

	protected function createComponentByReference(): Form
	{
		$form = new Form();
		$replace = function () use (&$form): void {
			$form = new Form();
		};
		if ($this->flag) {
			$form->addText('a');
			$replace();
			$form['a']->getValue();
		}

		return $form;
	}

	protected function createComponentIgnoredWrites(): Form
	{
		$form = new Form();
		if ($this->flag) {
			$form->addText('foreach');
			foreach ([new Form()] as $form) {
			}

			$form['foreach']->getValue();
		}

		if ($this->flag) {
			$form->addText('list');
			[$form] = [new Form()];
			$form['list']->getValue();
		}

		return $form;
	}

	protected function createComponentReference(): Form
	{
		$form = new Form();
		$other = new Form();
		if ($this->flag) {
			$form->addText('reference');
			$form = &$other;
			$form['reference']->getValue();
		}

		return $form;
	}

	protected function createComponentByReferenceArgument(): Form
	{
		$form = new Form();
		if ($this->flag) {
			$form->addText('c');
			replacedForm($form);
			$form['c']->getValue();
		}

		return $form;
	}

	protected function createComponentByReferenceParameter(): Form
	{
		$form = new Form();
		if ($this->flag) {
			$form->addText('fill');
			filledByReference($form);
			$form['fill']->getValue();
		}

		return $form;
	}

	protected function createComponentByValueArguments(): Form
	{
		$form = new Form();
		if ($this->flag) {
			$form->addText('value');
			filledByValue($form);
			$this->keep($form);
			preg_match('~x~', 'x', $matches);
			$form['value']->getValue();
		}

		return $form;
	}

	protected function createComponentClosureBody(): Form
	{
		$form = new Form();
		if ($this->flag) {
			$form->addText('d');
			$form->onSuccess[] = function (): void {
				$form = null;
			};
			$form['d']->getValue();
		}

		return $form;
	}

	protected function createComponentUnsetOther(): Form
	{
		$form = new Form();
		$tmp = 1;
		if ($this->flag) {
			$form->addText('f');
			unset($tmp);
			$form['f']->getValue();
		}

		return $form;
	}

	protected function createComponentProperty(): Form
	{
		$form = new Form();
		$inline = $form->addContainer('inline');
		if ($this->flag) {
			$inline->addSubmit('submit');
		}

		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	private function keep(Form $form): void
	{
	}

	public function succeeded(Form $form): void
	{
		$form->action = '/x';
		if (isset($form['inline']['submit'])) {
			$edit = $form['inline'];
			$edit['submit']->isSubmittedBy();
		}
	}

}

function filledByReference(Form &$form): void
{
	$form->addText('filled');
}

function filledByValue(Form $form): void
{
	$form->addText('filled');
}
