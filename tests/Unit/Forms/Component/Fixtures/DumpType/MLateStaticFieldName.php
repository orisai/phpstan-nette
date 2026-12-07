<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

// Not final, in an open project: `static::` reads the class's own constant, a subclass redeclaring it is not assumed.
class MLateStaticFieldName extends Control
{

	protected const NAME = 'name';

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText(static::NAME);

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']['name']); // => Nette\Forms\Controls\TextInput
	}

}

final class MLateStaticFieldNameFinal extends Control
{

	protected const NAME = 'name';

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText(static::NAME);

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']['name']); // => Nette\Forms\Controls\TextInput
		$this['form']['other']->getName(); // !! Form component 'other' does not exist.
	}

}
