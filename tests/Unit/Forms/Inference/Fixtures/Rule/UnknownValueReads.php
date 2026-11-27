<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Nette\Forms\Controls\DateTimeControl;

final class UnknownValueReads
{

	// G12-01: Form field 'nope' may be missing from the values. [orisai.nette.forms.possiblyMissingValue] (tip: Form shape opened by: dynamic_name)
	public function g12_01(string $name): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->addText($name);
		$form->getValues()->nope;
	}

	// G12-02: Form field 'nope' may be missing from the values. [orisai.nette.forms.possiblyMissingValue] (tip: Form shape opened by: extension_method)
	public function g12_02(): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->addSomethingUnknown();
		$form->getValues()->nope;
	}

	// G12-03: Form field 'nope' may be missing from the values. [orisai.nette.forms.possiblyMissingValue] (tip: Form shape opened by: dynamic_name,extension_method)
	public function g12_03(string $name): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->addText($name);
		$form->addSomethingUnknown();
		$form->getValues()->nope;
	}

	// G12-04: no error — setFormat(FormatTimestamp) yields a precise int|null, so 'a' is a known field.
	public function g12_04(): void
	{
		$form = new ApplicationForm();
		$form->addDate('a')->setFormat(DateTimeControl::FormatTimestamp);
		$form->getValues()->a;
	}

	// G12-05: no inference error with traced shapes off (factory not followed); the trace follows it: certainly missing
	public function g12_05(): void
	{
		$form = $this->buildForm();
		$form->getValues()->whatever;
	}

	// G12-06: Form field 'nope' is missing from the values, also read as an offset; the array read is PHPStan's. [orisai.nette.forms.missingValue]
	public function g12_06(): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->addSubmit('save');
		$form->getValues()->nope;
		$form->getValues()['nope'];
		$form->getValues()->save;
		$form->getValues('array')['nope'];
		$values = $form->getValues();
		if (isset($values->nope)) {
			$values->nope;
		}

		$values->nope ?? null;
	}

	// G12-07: an offset read of an open shape, as an ArrayHash and as an array.
	public function g12_07(string $name): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$form->addText($name);
		$form->getValues()['nope'];
		$form->getValues('array')['nope'];
	}

	// G12-08: a form-mutating callable whose invocation timing PHPStan answers MAYBE for may have added the accessed
	// name: possibly missing. [orisai.nette.forms.possiblyMissingValue]
	public function g12_08(): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$this->maybeInvoke(static function () use ($form): void {
			$form->addText('fromCallback');
		});
		$form->getValues()->nope;
	}

	// G12-09: Form field 'outer-a' is missing from the values: a separator means nothing on the values, which are keyed
	// by one component's own name. [orisai.nette.forms.missingValue]
	public function g12_09(): void
	{
		$form = new ApplicationForm();
		$outer = $form->addContainer('outer');
		$outer->addText('a');
		$form->getValues()['outer-a'];
		$form->getValues()['outer'];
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
