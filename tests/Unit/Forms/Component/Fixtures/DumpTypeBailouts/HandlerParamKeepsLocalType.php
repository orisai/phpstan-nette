<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

/** A handler parameter narrowed to the registered class keeps its nullability and the body's own narrowing. */
final class HandlerParamKeepsLocalType extends Control
{

	protected function createComponentForm(): HandlerParamKeepsLocalTypeForm
	{
		$form = new HandlerParamKeepsLocalTypeForm();
		$form->addText('a');
		$form->onSuccess[] = [$this, 'nullable'];
		$form->onSuccess[] = [$this, 'reassigned'];
		$form->onSuccess[] = [$this, 'narrowedFurther'];
		$form->onSuccess[] = [$this, 'reassignedInBranch'];
		$form->onSuccess[] = [$this, 'keptAcrossFlow'];

		return $form;
	}

	public function nullable(?Form $form): void
	{
		dumpType($form); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts\HandlerParamKeepsLocalTypeForm|null
		if ($form === null) {
			dumpType($form); // => null

			return;
		}

		dumpType($form); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts\HandlerParamKeepsLocalTypeForm
	}

	public function reassigned(Form $form): void
	{
		$form = new Form();
		dumpType($form); // => Nette\Application\UI\Form
	}

	public function narrowedFurther(Form $form): void
	{
		if ($form instanceof HandlerParamKeepsLocalTypeSubForm) {
			dumpType($form); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts\HandlerParamKeepsLocalTypeSubForm
		}

		dumpType($form); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts\HandlerParamKeepsLocalTypeForm
	}

	public function reassignedInBranch(Form $form, bool $flag): void
	{
		dumpType($form); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts\HandlerParamKeepsLocalTypeForm
		if ($flag) {
			$form = new Form();
		}

		dumpType($form); // => Nette\Application\UI\Form
	}

	/**
	 * @param list<string> $names
	 */
	public function keptAcrossFlow(Form $form, array $names): void
	{
		if (!$form->isValid()) {
			return;
		}

		foreach ($names as $name) {
			$form->addError($name);
			dumpType($form); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts\HandlerParamKeepsLocalTypeForm{a: string}
		}

		$this->flashMessage($form->getName() ?? '');
		dumpType($form); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts\HandlerParamKeepsLocalTypeForm{a: string}
	}

}

class HandlerParamKeepsLocalTypeForm extends Form
{

}

final class HandlerParamKeepsLocalTypeSubForm extends HandlerParamKeepsLocalTypeForm
{

}
