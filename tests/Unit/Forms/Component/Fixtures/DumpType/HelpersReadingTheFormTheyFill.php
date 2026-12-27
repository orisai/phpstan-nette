<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

// Helpers given the form while it is built make items of its rows, and so does the row factory the form keeps.

final class HelpersReadingTheFormTheyFill extends Control
{

	public function go(): void
	{
		dumpType($this['form']['filters'][0]['name']); // => Nette\Forms\Controls\TextInput
	}

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addDynamic('filters', function (FormContainer $row) use ($form): void {
			$row->addText('name');
			$row->addSelect('kind', null, $this->optionsOf($form['filters']->getContainers()));
		});
		foreach ($this->optionsOf($form['filters']->getContainers()) as $name => $caption) {
			$this->addQuestion($form, $name, $caption);
		}

		$this->prefill($form);
		$form->onSuccess[] = [$this, 'onSuccess'];

		return $form;
	}

	public function onSuccess(AppForm $form): void
	{
		$values = $this->valuesOf($form);
		if ($values === []) {
			$form['one']->addError('Empty');
		}
	}

	private function addQuestion(AppForm $form, string $name, string $caption): void
	{
		$form->addSelect($name, $caption, $this->optionsOf($form['filters']->getContainers()));
		$form->addSelect($name . '2', $caption, $this->optionsOf($form['filters']->getContainers()));
		$form->addSelect($name . '3', $caption, $this->optionsOf($form['filters']->getContainers()));
	}

	private function prefill(AppForm $form): void
	{
		foreach ($this->optionsOf($form['filters']->getContainers()) as $name => $caption) {
			$control = $form[$name];
			$control->setDefaultValue($caption);
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private function valuesOf(AppForm $form): array
	{
		$values = [];
		foreach ((array) $form->getValues() as $key => $value) {
			$values[$key] = $value;
		}

		return $values;
	}

	/**
	 * @param iterable<mixed> $rows
	 * @return array<'one'|'two', string>
	 */
	private function optionsOf(iterable $rows): array
	{
		return ['one' => 'One', 'two' => 'Two'];
	}

}
