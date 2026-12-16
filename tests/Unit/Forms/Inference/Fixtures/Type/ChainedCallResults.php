<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\Testing\assertType;

final class ChainedCallResults extends Control
{

	public function reads(): void
	{
		assertType('Nette\Forms\Controls\TextInput', $this->create()['r']);
		assertType('Nette\ComponentModel\IComponent', $this->create()->other()['s']);
		assertType('Nette\ComponentModel\IComponent', $this->create()->other()['r']);
		assertType('Nette\Forms\Controls\Checkbox', $this->create()->sibling()['s']);
		assertType('*ERROR*', $this->create()->sibling()['r']);
	}

	private function create(): ChainedCallResultsForm
	{
		$form = new ChainedCallResultsForm();
		$form->addText('r');

		return $form;
	}

}

final class ChainedCallResultsForm extends Form
{

	public ChainedCallResultsForm $other;

	public function other(): self
	{
		return $this->other;
	}

	public function sibling(): self
	{
		$form = new self();
		$form->addCheckbox('s');

		return $form;
	}

}
