<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures;

use Nette\Forms\Controls\TextArea;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;

// Add methods whose tags say what they add (on the method, or on the replicator class it returns): a replicator is its
// tag; an `@orisai-nette-form-adds` child is of the tag's class, with the modifiers the body calls, beside what else the body adds.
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
	 * @orisai-nette-form-adds $name Nette\Forms\Controls\TextArea
	 */
	public function addNote(string $name): void
	{
		$this[$name] = new TextInput();
		$this['sneaky'] = new TextArea();
	}

	/**
	 * @orisai-nette-form-adds $name
	 */
	public function addNick(string $name): TextInput
	{
		return $this->addText($name)->setNullable();
	}

	/**
	 * @orisai-nette-form-adds $first Nette\Forms\Controls\TextArea
	 * @orisai-nette-form-adds $second Nette\Forms\Controls\SelectBox
	 */
	public function addPair(string $first, string $second): void
	{
		$this->addText($first)->setRequired();
		$this->addText($second);
	}

}
