<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\Testing\assertType;

final class FilteredValues
{

	public function filterRunByValidate(): void
	{
		$form = new AppForm();
		$form->addText('x')->addFilter(static fn (string $value): int => (int) $value);
		$form->addText('y');
		$form->validate();
		assertType('int|string', $form['x']->getValue());
		assertType('string', $form['y']->getValue());
		assertType('int|string', $form->getValues()->x);
	}

	public function filterRunByFireEvents(): void
	{
		$form = new AppForm();
		$form->addText('x')->addFilter(static fn (string $value): int => (int) $value);
		$form->fireEvents();
		assertType('int|string', $form['x']->getValue());
	}

	public function filterInACondition(): void
	{
		$form = new AppForm();
		$form->addText('x')->addCondition(Form::Filled)->addFilter(static fn (string $value): float => (float) $value);
		assertType('float|string', $form['x']->getValue());
	}

	public function filterOfUnknownResult(callable $filter): void
	{
		$form = new AppForm();
		$form->addText('x')->addFilter($filter);
		assertType('bool|float|int|string|Stringable', $form['x']->getValue());
	}

}
