<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Vendor;

use Nette\Application\UI\Control;
use Nette\Forms\Container;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Form;
use function assert;

// The shape of a vendor data grid: a component, no form, building its inner form lazily, a container of filters with a
// control per column added on the first column, values written from the remembered filter in loops and branches.
class TracedVendorGrid extends Control
{

	/** @var array<string, TracedVendorColumn> */
	protected array $columns = [];

	/** @var array<string, mixed> */
	protected array $filter = [];

	/** @var array<string, mixed> */
	protected array $defaultFilter = [];

	protected int $perPage = 20;

	protected bool $strict = false;

	public function addColumn(string $name, string $label): TracedVendorColumn
	{
		$column = new TracedVendorColumn($this, $name);
		$this->columns[$name] = $column;
		$filters = $this->filters();
		$control = $filters->addText($name, $label);
		if (isset($this->defaultFilter[$name])) {
			$control->setDefaultValue($this->defaultFilter[$name]);
		}

		if ($this->strict) {
			$control->setRequired();
		}

		return $column;
	}

	public function filters(): Container
	{
		$form = $this->getForm();
		$filters = $form->getComponent('filters', false);
		if (!$filters instanceof Container) {
			$filters = $form->addContainer('filters');
		}

		return $filters;
	}

	public function getForm(): Form
	{
		$form = $this->getComponent('form');
		assert($form instanceof Form);

		return $form;
	}

	public function render(): void
	{
		$filter = $this->filter !== [] ? $this->filter : $this->defaultFilter;
		$form = $this->getForm();
		if ($filter !== []) {
			$form->setDefaults(['filters' => $filter]);
			foreach ($filter as $name => $value) {
				$control = $this->filters()->getComponent($name, false);
				if ($control !== null && $value !== null) {
					$form['count']->setValue(1);
				} elseif ($this->strict) {
					$form['count']->setDisabled();
				}
			}
		}

		foreach ($this->columns as $column) {
			if ($column->isEditable()) {
				$form['count']->setValue(2);
			}
		}

		$form['count']->setValue($this->perPage);
	}

	public function handleFilter(SubmitButton $button): void
	{
		$form = $button->getForm();
		assert($form instanceof Form);
		foreach ($form->getValues('array')['filters'] ?? [] as $name => $value) {
			if ($value !== '' && $value !== null) {
				$this->filter[$name] = $value;
			} else {
				unset($this->filter[$name]);
			}
		}
	}

	public function handleReset(SubmitButton $button): void
	{
		$this->filter = [];
		$form = $button->getForm();
		assert($form instanceof Form);
		$form->setValues(['filters' => $this->defaultFilter], true);
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->setMethod(Form::GET);
		$buttons = $form->addContainer('buttons');
		$buttons->addSubmit('search')->onClick[] = [$this, 'handleFilter'];
		$buttons->addSubmit('reset')->onClick[] = [$this, 'handleReset'];
		$form->addSelect('count', 'Count', [10 => '10', 20 => '20', 50 => '50']);
		if ($this->strict) {
			$form['count']->setRequired();
		}

		return $form;
	}

}
