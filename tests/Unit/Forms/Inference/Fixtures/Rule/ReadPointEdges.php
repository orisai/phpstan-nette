<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

/**
 * Adds before a read: in every arm of an if/elseif/else, by a helper handed the form by a named argument, seen
 * through closures, and not by a helper rebinding its form parameter by destructuring.
 */
final class ReadPointEdges extends Control
{

	public bool $flag = false;

	public bool $other = false;

	public function handed(Form $form, bool $x): void
	{
		$form->addText('x');
		$shadowed = fn (Form $form) => $form['x'];
		$captured = fn () => $form['x'];
		$this['form']->addText('late');
		$bound = function () use ($x): void {
			$this['form']['late']->getValue();
		};
		$unbound = static function () use ($x): void {
			$this['form']['late']->getValue();
		};
		if ($x) {
			if ($this->other) {
				$form->addText('e');
			} elseif ($this->flag) {
				$form->addText('e');
			} else {
				$form->addText('e');
			}

			$form['e']->getValue();
			$this->addTo(form: $form);
			$form['h']->getValue();
		}
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		if ($this->flag) {
			$form->addText('late');
		}

		return $form;
	}

	private function addTo(Form $form): void
	{
		$form->addText('h');
	}

	public function destructured(): void
	{
		$this['form']['late']->getValue();
		$this->rebinds($this['form']);
		$this['form']['late']->getValue();
	}

	/**
	 * @param array<int, Form> $forms
	 */
	private function rebinds(Form $form, array $forms = []): void
	{
		$pick = static fn (array $all): int => 0;
		[$form, $forms[$pick((static fn (): array => [(static fn (): int => $z = 0)()])())]] = [$forms[0] ?? $form, $form];
		$form->addText('late');
	}

}
