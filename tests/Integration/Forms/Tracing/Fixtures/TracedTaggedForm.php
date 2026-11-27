<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures;

use Nette\Forms\Controls\TextArea;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;

// Add methods whose tags say what they add (on the method, or on the replicator class it returns): the trace takes the
// tag, not the body.
final class TracedTaggedForm extends Form
{

	public function addRows(string $name, callable $factory): TracedRows
	{
		$rows = new TracedRows();
		$this[$name] = $rows;
		$this['sneaky'] = new TextInput();

		return $rows;
	}

	/**
	 * @form-adds $name Nette\Forms\Controls\TextArea
	 */
	public function addNote(string $name): void
	{
		$this[$name] = new TextInput();
		$this['sneaky'] = new TextArea();
	}

}
