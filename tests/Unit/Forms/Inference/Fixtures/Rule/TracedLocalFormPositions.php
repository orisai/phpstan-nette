<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

final class TracedLocalFormPositions
{

	// TP-01: Form component 'late' does not exist. — read before the add, it throws on every path: where the trace and
	// the old engine contradict on a form the body created, the read takes the trace's answer (design-rulings.md)
	public function tp01(): void
	{
		$form = new ApplicationForm();
		$form['late'];
		$form->addText('late');
	}

	// TP-02: no error — the add ran before the read; the trace's form at the read lacks `late`
	public function tp02(): void
	{
		$form = new ApplicationForm();
		$form->addText('early');
		$form['early'];
		$form->addText('late');
	}

	// TP-03: Form component 'maybe' may not exist. — added on some paths only
	public function tp03(bool $c): void
	{
		$form = new ApplicationForm();
		if ($c) {
			$form->addText('maybe');
		}

		$form['maybe'];
	}

	// TP-04: no error — the read inside the branch that added it; `other` read before its add under ?? finds nothing
	public function tp04(bool $c): void
	{
		$form = new ApplicationForm();
		if ($c) {
			$form->addText('inside');
			$form['inside']->setRequired();
		}

		$form['other'] ?? null;
		$form->addText('other');
	}

	// TP-05: Form component 'first' does not exist. — the rebound local holds the second form, which never got `first`
	public function tp05(): void
	{
		$form = new ApplicationForm();
		$form->addText('first');
		$form = new ApplicationForm();
		$form->addText('second');
		$form['first'];
	}

}
