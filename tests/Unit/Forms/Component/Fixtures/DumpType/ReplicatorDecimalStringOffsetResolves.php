<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

/**
 * A replicator offset whose VALUE is not statically known, but whose TYPE PHPStan proves is a
 * decimal-integer string - the same on-demand row an integer offset names. `(string) $i` reaches that
 * type with no annotation at all.
 *
 * Any other string offset names a row too (the replicator row rule of 2026-11-27: any valid name creates a row,
 * an invalid one throws): a plain string, a numeric-string and a string that can not collapse to an int key.
 */
final class ReplicatorDecimalStringOffsetResolves
{

	private function form(): ApplicationForm
	{
		$form = new ApplicationForm();
		$rep = $form->addDynamic('rep', static function (FormContainer $c): void {
			$c->addText('a');
		});
		$rep->addSubmit('addNode', 'Add');

		return $form;
	}

	public function castOfAnInteger(int $i): void
	{
		$form = $this->form();
		$key = (string) $i;
		dumpType($form['rep'][$key]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{a: string}
		dumpType($form['rep'][$key]['a']); // => Nette\Forms\Controls\TextInput
	}

	/** @param numeric-string $k */
	public function numericStringIsARow(string $k): void
	{
		$form = $this->form();
		dumpType($form['rep'][$k]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{a: string}
	}

	/** @param non-decimal-int-string $k */
	public function provenNonRowIsARow(string $k): void
	{
		$form = $this->form();
		dumpType($form['rep'][$k]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{a: string}
	}

	public function plainStringIsARow(string $k): void
	{
		$form = $this->form();
		dumpType($form['rep'][$k]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{a: string}
	}

	// The trace names the replicator by the subclass the double's addDynamic() declares, so the own child is the button
	// the double's addSubmit() creates.
	public function constantOwnChildStillWins(): void
	{
		$form = $this->form();
		dumpType($form['rep']['addNode']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSubmitButton
	}

}
