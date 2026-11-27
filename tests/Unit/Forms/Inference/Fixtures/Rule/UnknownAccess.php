<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Nette\Forms\Controls\DateTimeControl;

final class UnknownAccess
{

	// G12-01: Form component 'nope' may not exist; the form shape is open. [orisai.nette.component.possiblyNoSuchComponent] (tip: Form shape opened by: dynamic_name)
	public function g12_01(string $name): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->addText($name);
		$form['nope'];
	}

	// G12-02: Form component 'nope' may not exist; the form shape is open. [orisai.nette.component.possiblyNoSuchComponent] (tip: Form shape opened by: unfollowed_call)
	public function g12_02(): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->addSomethingUnknown();
		$form['nope'];
	}

	// G12-03: Form component 'nope' may not exist; the form shape is open. [orisai.nette.component.possiblyNoSuchComponent] (tip: Form shape opened by: dynamic_name,unfollowed_call)
	public function g12_03(string $name): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->addText($name);
		$form->addSomethingUnknown();
		$form['nope'];
	}

	// G12-04: no error — setFormat(FormatTimestamp) yields a precise int|null, so 'a' is a known field.
	public function g12_04(): void
	{
		$form = new ApplicationForm();
		$form->addDate('a')->setFormat(DateTimeControl::FormatTimestamp);
		$form['a'];
	}

	// G12-05: Form component 'whatever' does not exist. [orisai.nette.component.noSuchComponent] — the trace follows the factory
	public function g12_05(): void
	{
		$form = $this->buildForm();
		$form['whatever'];
	}

	// G12-06: Form component 'nope' does not exist. [orisai.nette.component.noSuchComponent]
	public function g12_06(): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form['nope'];
	}

	// G12-07: Form component 'nope' does not exist. [orisai.nette.component.noSuchComponent]
	public function g12_07(): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form['nope'];
	}

	// G12-08: Form component 'nope' does not exist. [orisai.nette.component.noSuchComponent] — the private helper invokes the
	// callable, which adds another name
	public function g12_08(): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$this->maybeInvoke(static function () use ($form): void {
			$form->addText('fromCallback');
		});
		$form['nope'];
	}

	private function maybeInvoke(callable $mutator): void
	{
		$mutator();
	}

	private function buildForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('a');

		return $form;
	}

}
