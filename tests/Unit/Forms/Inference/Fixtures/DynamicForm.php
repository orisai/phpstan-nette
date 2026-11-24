<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures;

use Nette\Application\UI\Multiplier;
use Nette\Forms\Container;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\Checkbox;
use Nette\Forms\Controls\SelectBox;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Controls\UploadControl;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BaseFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

/**
 * A form built from configuration rows: every control name, type, item list, rule and flag comes from runtime data.
 */
final class DynamicForm extends BaseFormControl
{

	/** @var list<array{name: string, type: string, label: string, items: array<string, string>, required: bool, disabled: bool, omitted: bool, default: mixed, rule: string|null, scope: list<string>}> */
	private array $rows = [];

	/** @var list<string> */
	private array $buttons = [];

	/** @var array<string, mixed> */
	private array $stored = [];

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		foreach ($this->rows as $row) {
			switch ($row['type']) {
				case 'select':
					$control = $form->addSelect($row['name'], $row['label'], $row['items']);
					break;
				case 'checkbox':
					$control = $form->addCheckbox($row['name'], $row['label']);
					break;
				case 'integer':
					$control = $form->addInteger($row['name'], $row['label']);
					break;
				default:
					$control = $form->{'add' . $row['type']}($row['name'], $row['label']);
			}

			if (!$control instanceof BaseControl) {
				continue;
			}

			$control->setRequired($row['required']);
			$control->setDisabled($row['disabled']);
			$control->setOmitted($row['omitted']);
			$control->setDefaultValue($row['default']);
			if ($row['rule'] !== null) {
				$control->addRule($row['rule'], null)
					->addFilter(static function ($value) use ($form) {
						dumpType($form->getValues());

						return $value;
					});
			}
		}

		$group = $form->addContainer('extra');
		foreach ($this->rows as $row) {
			$group->addText($row['name']);
		}

		$form->addDynamic('lines', function (FormContainer $line): void {
			foreach ($this->rows as $row) {
				$line->addText($row['name']);
			}
		});

		$form->addSubmit('save');
		foreach ($this->buttons as $buttonName) {
			$button = $form->addSubmit($buttonName);
			$button->setValidationScope([$form[$this->rows[0]['name']]]);
			$button->onClick[] = static function (SubmitButton $button) use ($form): void {
				dumpType($form->getValues());
			};
		}

		$static = $form->addText('title');
		dumpType($form->getValues());
		dumpType($form->getValues('array'));
		dumpType($form['title']);
		dumpType($form[$this->rows[0]['name']]);
		dumpType($form->getComponent($this->rows[0]['name']));
		dumpType($static->getValue());

		dumpType($form['code']);
		if (isset($form['code'])) {
			dumpType($form['code']);
		}

		$form->setDefaults(['title' => 'x', 'titel' => 'y']);
		$form->setDefaults($this->rows[0]);
		$form->setDefaults($this->stored);
		$form[$this->rows[0]['name']]->setValue('x');
		$named = $form[$this->rows[0]['name']];
		if ($named instanceof BaseControl) {
			$named->setDefaultValue(5);
		}

		$form->onValidate[] = static function (Form $form): void {
			dumpType($form->getValues());
		};
		$form->onError[] = static function (Form $form): void {
			dumpType($form->getUntrustedValues());
			$form->getValues();
		};
		$form->onSubmit[] = static function (Form $form): void {
			dumpType($form->getValues());
			if ($form->hasErrors()) {
				dumpType($form->getUntrustedValues());
			} else {
				dumpType($form->getValues());
			}
		};
		$form->onSuccess[] = function (Form $form): void {
			$object = $form->getValues();
			dumpType($object);
			echo $object->title;
			echo $object->{$this->rows[0]['name']};
			$array = $form->getValues('array');
			echo $array['title'];
			echo $array['anything'];
			$mapped = $form->getValues(DynamicFormDto::class);
			echo $mapped->title;
			echo $mapped->code;
			dumpType($object[$this->rows[0]['name']]);
			dumpType($array[$this->rows[0]['name']]);
			dumpType($mapped->{$this->rows[0]['name']});
			dumpType($form->getComponent($this->rows[0]['name'], false));
			dumpType($form['code']);
			if (isset($form['code'])) {
				dumpType($form['code']);
			}

			if ($form->getComponent('code', false) !== null) {
				dumpType($form->getComponent('code', false));
			}

			foreach ($form->getComponents() as $control) {
				if ($control instanceof TextInput) {
					dumpType($control->getValue());
				}
			}
		};

		return $form;
	}

	public function handleSubmitted(): void
	{
		$form = $this['form'];
		dumpType($form->getValues());
		if ($form->isSubmitted() && $form->isValid()) {
			dumpType($form->getValues());
		}

		if ($form->isSuccess()) {
			dumpType($form->getValues('array'));
		}

		if (!$form->isSubmitted()) {
			dumpType($form->getUntrustedValues());
		}

		$form->setDefaults($this->rows[0]);
		$form->setDefaults(['title' => 'x', 'titel' => 'y']);
		$form->setMappedType(DynamicFormDto::class);
	}

	/**
	 * A processor of the dynamic form: a specific name with and without an existence check, and the controls by class.
	 */
	private function process(Form $form): void
	{
		dumpType($form['code']);
		dumpType($form->getComponent('code'));
		if (isset($form['code'])) {
			dumpType($form['code']);
		}

		if ($form->getComponent('code', false) !== null) {
			dumpType($form->getComponent('code', false));
		}

		foreach ($form->getComponents() as $name => $control) {
			dumpType($control);
			if ($control instanceof TextInput) {
				dumpType($control->getValue());
				dumpType($control->isFilled());
				if ($control->isRequired()) {
					dumpType($control->getValue());
				}
			} elseif ($control instanceof SelectBox) {
				dumpType($control->getValue());
				dumpType($control->getItems());
			} elseif ($control instanceof Checkbox) {
				dumpType($control->getValue());
			} elseif ($control instanceof UploadControl) {
				dumpType($control->getValue());
			} elseif ($control instanceof Container) {
				dumpType($control->getValues());
			}
		}

		foreach ($form->getControls() as $control) {
			dumpType($control);
			if ($control instanceof TextInput) {
				dumpType($control->getValue());
			}
		}
	}

	public function processBuilt(): void
	{
		$form = $this['form'];
		$this->process($form);
		dumpType($form['code']);
		if (isset($form['code'])) {
			dumpType($form['code']);
		}

		foreach ($form->getComponents() as $control) {
			if ($control instanceof TextInput) {
				dumpType($control->getValue());
			}
		}
	}

}

final class DynamicFormDto
{

	public string $title;

	public string $code;

}

/**
 * Control names from runtime data, every control added by a literal method: a specific name read without an existence
 * check.
 */
final class DynamicNamesOnly extends BaseFormControl
{

	/** @var list<string> */
	private array $names = [];

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		foreach ($this->names as $name) {
			$form->addText($name)->setRequired();
		}

		dumpType($form['code']);
		if (isset($form['code'])) {
			dumpType($form['code']);
		}

		if ($form->getComponent('code', false) !== null) {
			dumpType($form->getComponent('code', false));
		}

		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form['code']);
			foreach ($form->getControls() as $control) {
				if ($control instanceof TextInput) {
					dumpType($control->getValue());
					if ($control->isRequired()) {
						dumpType($control->getValue());
					}
				}
			}
		};

		return $form;
	}

}

/**
 * A static form beside the dynamic one: a key naming no control is reported only where the shape is closed, and a
 * computed name reads what the component model declares, not the union of the known children.
 */
final class StaticFormBeside extends BaseFormControl
{

	private string $name = '';

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('title');
		$form->addCheckbox('agree');
		$form->setDefaults(['title' => 'x', 'titel' => 'y']);
		$form->onSuccess[] = function (Form $form): void {
			dumpType($form[$this->name]);
			dumpType($form->getComponent($this->name));
			dumpType($form->getComponent($this->name, false));
			dumpType($form->offsetGet($this->name));
			$named = $form[$this->name];
			if ($named instanceof Checkbox) {
				dumpType($named->getValue());
			}

			dumpType($form[$this->name === '' ? 'title' : 'agree']);
			$values = $form->getValues();
			dumpType($values[$this->name]);
			dumpType($values->{$this->name});
			$array = $form->getValues('array');
			dumpType($array[$this->name]);
			dumpType($array[$this->name === '' ? 'title' : 'agree']);
		};

		return $form;
	}

	public function container(Container $container): void
	{
		$container->setDefaults(['title' => 'x', 'titel' => 'y']);
	}

}

/**
 * Explicit reads of a name a form whose controls are added through a dynamic method name may hold: possibly missing in
 * the builder, in its handlers and in other methods reading it, unless guarded.
 */
final class DynamicMethodGuards extends BaseFormControl
{

	/** @var list<string> */
	private array $names = [];

	private string $method = 'addText';

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		foreach ($this->names as $name) {
			$form->{$this->method}($name);
		}

		$form->addText('title');
		dumpType($form['code']);
		dumpType($form->getComponent('code'));
		dumpType($form->offsetGet('code'));
		dumpType($form['code'] ?? null);
		dumpType($form['title']);
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form['code']);
			dumpType($form->getComponent('code'));
			if ($form->getComponent('code', false) !== null) {
				dumpType($form['code']);
				dumpType($form->getComponent('code'));
			}

			if (!isset($form['code'])) {
				return;
			}

			dumpType($form['code']);
		};
		$form->onSuccess[] = [$this, 'handled'];

		return $form;
	}

	public function handled(Form $form): void
	{
		dumpType($form['code']);
		dumpType($form['title']);
	}

	public function handleRefresh(): void
	{
		dumpType($this['form']['code']);
		dumpType($this['form']->getComponent('code'));
		$form = $this['form'];
		if (isset($form['code'])) {
			dumpType($form['code']);
		}
	}

	protected function createComponentItems(): Multiplier
	{
		return new Multiplier(static function (string $id): ApplicationForm {
			$form = new ApplicationForm();
			$form->addText('amount');

			return $form;
		});
	}

	public function handleItem(): void
	{
		dumpType($this['items']['5']);
	}

}

/**
 * A processor narrowing the controls of a dynamic form by class: each class's own values, isFilled() excluding the
 * empty value, isRequired() narrowing nothing, and no check reported as always true.
 */
final class DynamicFormProcessor
{

	public function process(Form $form): void
	{
		foreach ($form->getControls() as $control) {
			if ($control instanceof TextInput) {
				if ($control->isFilled()) {
					dumpType($control->getValue());
					if ($control->isFilled()) {
						dumpType($control->getValue());
					}

					$control->setValue('');
					dumpType($control->getValue());
				}

				if ($control->isRequired()) {
					dumpType($control->getValue());
				}
			} elseif ($control instanceof \Nette\Forms\Controls\TextArea || $control instanceof \Nette\Forms\Controls\HiddenField) {
				dumpType($control->getValue());
			} elseif ($control instanceof Checkbox) {
				if ($control->isFilled()) {
					dumpType($control->getValue());
				}
			} elseif ($control instanceof SelectBox) {
				if ($control->isFilled()) {
					dumpType($control->getValue());
				}
			} elseif ($control instanceof \Nette\Forms\Controls\MultiSelectBox) {
				dumpType($control->getValue());
				if ($control->isFilled()) {
					dumpType($control->getValue());
				}
			} elseif ($control instanceof \Nette\Forms\Controls\RadioList || $control instanceof \Nette\Forms\Controls\CheckboxList) {
				// PHPStan asks a type-specifying extension only on a receiver of one class.
				if ($control->isFilled()) {
					dumpType($control->getValue());
				}
			} elseif ($control instanceof UploadControl) {
				if ($control->isFilled()) {
					dumpType($control->getValue());
				}
			} elseif ($control instanceof \Nette\Forms\Controls\DateTimeControl || $control instanceof \Nette\Forms\Controls\ColorPicker) {
				dumpType($control->getValue());
			} elseif ($control instanceof BaseControl) {
				dumpType($control->getValue());
			}
		}
	}

	public function validated(Form $form): void
	{
		$form->onSuccess[] = static function (Form $form): void {
			foreach ($form->getComponents() as $control) {
				if ($control instanceof TextInput && $control->isRequired()) {
					dumpType($control->getValue());
				}
			}
		};
	}

}
