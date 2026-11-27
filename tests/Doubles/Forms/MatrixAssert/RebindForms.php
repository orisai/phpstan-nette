<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert;

use Nette\Utils\ArrayHash;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function OriPhpstan\Nette\Forms\Testing\assertComponent;
use function OriPhpstan\Nette\Forms\Testing\assertFormValues;

// A local rebound to an object the trace does not know (a parameter by reference, a destructured element, a caught
// exception on some path) is not typed; a foreach rebinding it may leave the form it held.
final class RebindForms
{

	public function foreachRebind(): void
	{
		$form = new AppForm();
		$form->addText('base');
		foreach ($this->formList() as $form) {
			$form->addText('x');
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  base?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  ...<IComponent>,
			}
			OUTPUT);
	}

	public function refRebind(AppForm $other): void
	{
		$form = new AppForm();
		$form->addText('a');
		$form =& $other;
		$form->addText('b');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
			OUTPUT);
	}

	public function catchRebind(): void
	{
		$form = new AppForm();
		$form->addText('a');
		try {
			$this->risky();
		} catch (\Throwable $form) {
			$form->addText('ghost');
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
			OUTPUT);
	}

	/**
	 * @param array<AppForm> $pair
	 */
	public function destructureRebind(array $pair): void
	{
		$form = new AppForm();
		$form->addText('a');
		[$form] = $pair;
		$form->addText('b');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
			OUTPUT);
	}

	public function factoryAssignHandler(): void
	{
		$form = $this->createBase();
		$form->addText('name');
		$form->onSuccess[] = function (AppForm $f, ArrayHash $values) use ($form): void {
			assertFormValues($values, 'Nette\Utils\ArrayHash{email: string, name: string}');
		};
	}

	private function risky(): void
	{
	}

	private function createBase(): AppForm
	{
		$form = new AppForm();
		$form->addText('email');

		return $form;
	}

	/**
	 * @return list<AppForm>
	 */
	private function formList(): array
	{
		return [];
	}

}
