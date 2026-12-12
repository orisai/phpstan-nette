<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;

// The attachment domain reads a statement's assignments where they run (PositionEffects::assigned()), so a call later in
// the same statement sees them, as in the separate statements below each.
final class StatementOrderAttachment extends Form
{

	public function attachedEarlierInTheStatement(): void
	{
		$input = new TextInput();
		$this->seen($this['a'] = $input, $input->getForm());
	}

	public function attachedInAnEarlierStatement(): void
	{
		$input = new TextInput();
		$this['a'] = $input;
		$input->getForm();
	}

	public function attachedInAnEarlierArrayItem(): void
	{
		$input = new TextInput();
		[$this['b'] = $input, $input->getForm()];
	}

	public function assignedEarlierInTheStatement(): void
	{
		$this->seen($input = new TextInput(), $input->getForm());
	}

	public function assignedInAnEarlierStatement(): void
	{
		$input = new TextInput();
		$input->getForm();
	}

	public function attachedThroughALocalAssignedEarlierInTheStatement(): void
	{
		$input = new TextInput();
		$this->seen($form = new Form(), $form['x'] = $input, $input->getForm());
	}

	/**
	 * @param mixed ...$arguments
	 */
	private function seen(...$arguments): void
	{
	}

}
