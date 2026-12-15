<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Form;
use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

final class PropertyBoundThroughLocal
{

	private Form $form;

	public function build(): void
	{
		$form = new Form();
		$this->form = $form;
		$form->addText('a');
		dumpFormValues($this->form);
		$this->form['a']->getValue();
	}

	public function rebind(): void
	{
		$this->form = new Form();
	}

	public function read(): void
	{
		dumpFormValues($this->form);
		$this->form['a']->getValue();
	}

}
