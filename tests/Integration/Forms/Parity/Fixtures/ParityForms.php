<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures;

use Closure;
use Kdyby\Replicator\Container as Replicator;
use Nette\Application\AbortException;
use Nette\Forms\Container;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Form;
use Nette\InvalidStateException;
use ReflectionObject;
use Throwable;
use TypeError;
use function array_keys;
use function array_map;
use function assert;
use function get_class;
use function implode;
use function is_array;
use function is_object;
use function is_string;
use function iterator_to_array;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function var_export;
use const E_NOTICE;
use const E_USER_DEPRECATED;
use const E_WARNING;

final class ParityForms
{

	/**
	 * @return array{getValues: object, getValuesNull: object, getUntrustedValues: object, getUntrustedValuesNull: object}
	 */
	public static function mappedValues(): array
	{
		$form = new Form();
		$form->setMappedType(ParityValuesDto::class);
		$form->addText('name');

		return [
			'getValues' => $form->getValues(),
			'getValuesNull' => $form->getValues(null),
			'getUntrustedValues' => $form->getUntrustedValues(),
			'getUntrustedValuesNull' => $form->getUntrustedValues(null),
		];
	}

	/**
	 * @return array{object: object, array: array<mixed>}
	 */
	public static function nestedMappedContainer(): array
	{
		$form = new Form();
		$form->addText('title');
		$person = $form->addContainer('person');
		$person->setMappedType(ParityValuesDto::class);
		$person->addText('name');

		return ['object' => $form->getValues(), 'array' => $form->getValues('array')];
	}

	public static function submitWithHandler(Closure $handler): SubmitButton
	{
		return (new Form())->addSubmit('save', 'Save', $handler);
	}

	public static function enumCases(): object
	{
		$form = new Form();
		$form->addSelect('kind', null, ['a' => 'A', 'b' => 'B'])->setDefaultValue('a');
		$form->addSelect('number', null, [1 => 'One', 2 => 'Two'])->setDefaultValue(2);

		return $form->getValues(ParityEnumDto::class);
	}

	public static function enumOutsideTheCases(): object
	{
		$form = new Form();
		$form->addText('kind')->setDefaultValue('c');

		return $form->getValues(ParityEnumDto::class);
	}

	/**
	 * @param array<mixed>|null $httpData
	 * @return array{single: mixed, multi: mixed}
	 */
	public static function uploads(?array $httpData, bool $nullable): array
	{
		$form = new ParitySubmittedForm($httpData);
		$single = $form->addUpload('single');
		$multi = $form->addMultiUpload('multi');
		if ($nullable) {
			$single->setNullable();
			$multi->setNullable();
		}

		$values = $form->getValues('array');

		return ['single' => $values['single'], 'multi' => $values['multi']];
	}

	/**
	 * @param array<mixed>|null $httpData
	 * @return array<mixed>
	 */
	public static function castValuesAfterValidation(?array $httpData): array
	{
		$form = new ParitySubmittedForm($httpData);
		$form->addText('ruled')->addRule(Form::Integer);
		$form->addInteger('native');
		$form->addFloat('nativeFloat');
		$form->isValid();

		return $form->getUntrustedValues('array');
	}

	/**
	 * @param array<mixed> $httpData
	 * @return array{valid: bool, values: array<mixed>}
	 */
	public static function enumRule(array $httpData): array
	{
		$form = new ParitySubmittedForm($httpData);
		$form->addText('kind')->addRule(Form::Enum, null, ParityKind::class);
		$form->addText('number')->addRule(Form::Enum, null, ParityNumber::class);
		$form->addSelect('select', null, [1 => 'One', 2 => 'Two', 3 => 'Three'])->addRule(
			Form::Enum,
			null,
			ParityNumber::class,
		);

		return ['valid' => $form->isValid(), 'values' => $form->getUntrustedValues('array')];
	}

	public static function radioControlPart(string $key): string
	{
		$form = new Form();
		$form->addRadioList('size', null, ['s' => 'S', 1 => 'One']);

		return (string) $form['size']->getControlPart($key)->getAttribute('value');
	}

	/**
	 * @return list<string>
	 */
	public static function replicatorRowAfterSetFactory(): array
	{
		$form = new Form();
		$replicator = new Replicator(static function (Container $row): void {
			$row->addText('first');
		});
		$form['rows'] = $replicator;
		$replicator->setFactory(static function (Container $row): void {
			$row->addText('second');
		});
		$row = $replicator[0];
		assert($row instanceof Container);

		return array_map('strval', array_keys(iterator_to_array($row->getComponents())));
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function modifiersTheDomainModels(): array
	{
		$form = new Form();
		$form->addText('required')->setRequired();
		$form->addText('notRequired')->setRequired(false);
		$form->addText('message')->setRequired('Fill it');
		$form->addText('filled')->addRule(Form::Filled);
		$form->addText('conditional')->addCondition(Form::Filled)->setRequired();
		$form->addText('disabled')->setDisabled();
		$form->addText('disabledKept')->setDisabled()->setOmitted(false);
		$form->addText('omitted')->setOmitted();
		$form->addText('nullable')->setNullable();
		$named = new Form('named');

		return [
			'required' => [
				$form['required']->isRequired(),
				$form['notRequired']->isRequired(),
				$form['message']->isRequired(),
				$form['filled']->isRequired(),
				$form['conditional']->isRequired(),
			],
			'omitted' => [
				$form['disabled']->isOmitted(),
				$form['disabledKept']->isOmitted(),
				$form['omitted']->isOmitted(),
			],
			'nullable' => $form['nullable']->getValue(),
			'tracker' => [isset($form[Form::TrackerId]), isset($named[Form::TrackerId]), $named[Form::TrackerId]->isOmitted()],
		];
	}

	/**
	 * @return array<mixed>
	 */
	public static function defaultsReadBack(): array
	{
		$form = new Form();
		$form->addText('count')->setDefaultValue(5);
		$form->addHidden('id');
		$form->addInteger('age');
		$form->setDefaults(['id' => 3, 'age' => '7']);

		return $form->getValues('array');
	}

	/**
	 * @param array<mixed>|null $httpData
	 * @return array<string, string>
	 */
	public static function getValuesInHandlers(?array $httpData): array
	{
		$seen = [];
		$attempt = static function (Form $form): string {
			$warned = false;
			set_error_handler(static function () use (&$warned): bool {
				$warned = true;

				return true;
			});
			try {
				$form->getValues();
				$result = $warned ? 'warning' : 'values';
			} catch (InvalidStateException $e) {
				$result = 'throws';
			} finally {
				restore_error_handler();
			}

			return $result;
		};
		$form = new ParitySubmittedForm($httpData);
		$form->addText('n')->addRule(Form::Integer)->addRule(static function () use ($form, $attempt, &$seen): bool {
			$seen['rule'] = $attempt($form);

			return true;
		}, 'x');
		$form->addSubmit('save');
		$form->onValidate[] = static function (Form $form) use ($attempt, &$seen): void {
			$seen['onValidate'] = $attempt($form);
		};
		$form->onError[] = static function (Form $form) use ($attempt, &$seen): void {
			$seen['onError'] = $attempt($form);
		};
		$form->onSuccess[] = static function (Form $form) use ($attempt, &$seen): void {
			$seen['onSuccess'] = $attempt($form);
		};
		$form->fireEvents();

		return $seen;
	}

	/**
	 * @param array<mixed>|null $httpData
	 * @return array{getValues: string, untrustedBeforeValidation: string, untrustedAfterValidation: string}
	 */
	public static function intMapping(?array $httpData): array
	{
		$mapped = static function (callable $map): string {
			$warned = false;
			set_error_handler(static function () use (&$warned): bool {
				$warned = true;

				return true;
			});
			try {
				$map();
				$result = 'mapped';
			} catch (TypeError $e) {
				$result = 'TypeError';
			} finally {
				restore_error_handler();
			}

			return ($warned ? 'warning, ' : '') . $result;
		};
		$form = static function () use ($httpData): Form {
			$form = new ParitySubmittedForm($httpData);
			$form->addText('n')->addRule(Form::Integer);

			return $form;
		};

		return [
			'getValues' => $mapped(static fn () => $form()->getValues(ParityIntDto::class)),
			'untrustedBeforeValidation' => $mapped(static fn () => $form()->getUntrustedValues(ParityIntDto::class)),
			'untrustedAfterValidation' => $mapped(static function () use ($form) {
				$validated = $form();
				$validated->isValid();

				return $validated->getUntrustedValues(ParityIntDto::class);
			}),
		];
	}

	/**
	 * @return list<string>
	 */
	public static function uninitializedByMapping(): array
	{
		$form = new ParitySubmittedForm(
			['kept' => '1', 'omitted' => '2', 'disabled' => '3', 'outOfScope' => '4', 'save' => 'x'],
		);
		$form->addInteger('kept');
		$form->addInteger('omitted')->setOmitted();
		$form->addInteger('disabled')->setDisabled();
		$form->addInteger('outOfScope');
		$form->addSubmit('save')->setValidationScope([$form['kept']]);
		$values = $form->getValues(ParityPartialDto::class);
		assert($values instanceof ParityPartialDto);
		$unset = [];
		foreach ((new ReflectionObject($values))->getProperties() as $property) {
			if (!$property->isInitialized($values)) {
				$unset[] = $property->getName();
			}
		}

		return $unset;
	}

	/**
	 * The handlers run for a submission by $button, and what getValues() reads in each, as array keys, ArrayHash keys
	 * and the initialized properties of a mapped object. $click is what the button's click handler does.
	 *
	 * @param array<mixed> $httpData
	 * @return list<string>
	 */
	public static function scopedSubmission(array $httpData, string $click): array
	{
		$log = [];
		$read = static function (string $event, Form $form) use (&$log): void {
			$array = $form->getValues('array');
			$hash = $form->getValues();
			$mapped = $form->getValues(ParityScopedDto::class);
			assert($mapped instanceof ParityScopedDto);
			$initialized = [];
			foreach ((new ReflectionObject($mapped))->getProperties() as $property) {
				if ($property->isInitialized($mapped)) {
					$initialized[] = $property->getName();
				}
			}

			$box = $array['box'];
			assert(is_array($box));
			$log[] = sprintf(
				'%s: array %s, box %s, ArrayHash %s, mapped %s',
				$event,
				implode(',', array_keys($array)),
				implode(',', array_keys($box)),
				implode(',', array_keys(iterator_to_array($hash))),
				implode(',', $initialized),
			);
		};
		$form = new ParitySubmittedForm($httpData);
		$name = $form->addText('name')->setRequired();
		$form->addContainer('box')->addText('inner');
		$form->addSubmit('save');
		$form->addSubmit('cancel')->setValidationScope([]);
		$form->addSubmit('partial')->setValidationScope([$name]);
		foreach (['save', 'cancel', 'partial'] as $buttonName) {
			$button = $form[$buttonName];
			assert($button instanceof SubmitButton);
			$button->onClick[] = static function (SubmitButton $button) use ($read, $click): void {
				$form = $button->getForm();
				assert($form instanceof Form);
				$read('onClick ' . $button->getName(), $form);
				if ($click === 'abort') {
					throw new AbortException();
				}

				if ($click === 'clear') {
					$form->onSuccess = [];
				}
			};
		}

		$form->onSuccess[] = static function (Form $form) use ($read): void {
			$read('onSuccess', $form);
		};
		$form->onError[] = static function () use (&$log): void {
			$log[] = 'onError';
		};
		$form->onSubmit[] = static function (Form $form) use ($read): void {
			$read('onSubmit', $form);
		};
		try {
			$form->fireEvents();
		} catch (AbortException $e) {
			$log[] = 'aborted';
		}

		return $log;
	}

	/**
	 * The handlers run when the replicator's add or remove button submits, and the validation scope of each button.
	 *
	 * @param array<mixed> $httpData
	 * @return list<string>
	 */
	public static function replicatorButtons(array $httpData): array
	{
		Replicator::register();
		$log = [];
		$form = new ParitySubmittedForm($httpData);
		$form->addText('name')->setRequired();
		$rows = new Replicator(static function (Container $row) use (&$log): void {
			$row->addText('label');
			$remove = $row->addSubmit('remove');
			$remove->addRemoveOnClick(static function () use (&$log): void {
				$log[] = 'remove callback';
			});
			$log[] = $remove->getValidationScope() === [] ? 'remove scope empty' : 'remove scope other';
		}, 1);
		$form['rows'] = $rows;
		$add = $rows->addSubmit('add');
		$add->setValidationScope([])->addCreateOnClick(true, static function () use (&$log): void {
			$log[] = 'add callback';
		});
		$form->onSuccess[] = static function () use (&$log): void {
			$log[] = 'onSuccess';
		};
		$form->onSubmit[] = static function (Form $form) use (&$log): void {
			$log[] = 'onSubmit ' . implode(',', array_keys($form->getValues('array')));
		};
		$form->fireEvents();

		return $log;
	}

	/**
	 * @param mixed $value
	 */
	public static function writtenValue(string $control, $value): string
	{
		$form = new Form();
		$controls = [
			'text' => static fn () => $form->addText('c'),
			'integer' => static fn () => $form->addInteger('c'),
			'checkbox' => static fn () => $form->addCheckbox('c'),
			'select' => static fn () => $form->addSelect('c', null, [1 => 'One', 2 => 'Two']),
			'multiselect' => static fn () => $form->addMultiSelect('c', null, [1 => 'One', 2 => 'Two']),
			'hidden' => static fn () => $form->addHidden('c'),
			'color' => static fn () => $form->addColor('c'),
		];
		$created = $controls[$control]();
		try {
			$created->setDefaultValue($value);
		} catch (Throwable $e) {
			return get_class($e);
		}

		$read = $created->getValue();

		return is_object($read) ? get_class($read) : var_export($read, true);
	}

	public static function writeKeyNamingNoControl(): string
	{
		$form = new Form();
		$form->addText('a');
		$form->setDefaults(['nope' => 1, 'a' => 'x']);
		$form->setValues(['nope' => 1], false);
		$value = $form['a']->getValue();
		assert(is_string($value));

		return $value;
	}

	/**
	 * Reading a control the values leave out of an ArrayHash: an omitted and a disabled one.
	 *
	 * @return list<string>
	 */
	public static function missingArrayHashReads(): array
	{
		$form = new Form();
		$form->addText('a');
		$form->addText('omitted')->setOmitted();
		$form->addText('disabled')->setDisabled();
		$values = $form->getValues();
		$seen = [];
		set_error_handler(static function (int $level) use (&$seen): bool {
			$seen[] = $level === E_WARNING ? 'warning' : ($level === E_NOTICE ? 'notice' : 'other');

			return true;
		});
		try {
			$seen[] = var_export($values->omitted, true);
			$seen[] = var_export($values->disabled, true);
		} finally {
			restore_error_handler();
		}

		$seen[] = isset($values->omitted) ? 'isset' : 'not isset';
		$seen[] = $values->omitted ?? 'coalesced';

		return $seen;
	}

	/**
	 * Reading an uninitialized property of a mapped object.
	 */
	public static function missingMappedRead(): string
	{
		$form = new Form();
		$form->addText('name')->setOmitted();
		$values = $form->getValues(ParityScopedDto::class);
		assert($values instanceof ParityScopedDto);
		$isset = isset($values->name) ? 'isset' : 'not isset';
		try {
			$values->name;
		} catch (Throwable $e) {
			return get_class($e) . ', ' . $isset;
		}

		return 'read, ' . $isset;
	}

	public static function setDefaultsUnknownKey(): string
	{
		$form = new Form();
		$form->addSelect('size', null, [1 => 'One']);
		try {
			$form->setDefaults(['size' => 9]);
		} catch (Throwable $e) {
			return get_class($e);
		}

		return 'written';
	}

	/**
	 * @param array<mixed>|null $httpData
	 * @return array<string, string>
	 */
	public static function getValuesUnderValidityConditions(?array $httpData): array
	{
		$seen = [];
		$attempt = static function (Form $form): string {
			$warned = false;
			set_error_handler(static function () use (&$warned): bool {
				$warned = true;

				return true;
			});
			try {
				$form->getValues();
				$result = $warned ? 'warning' : 'values';
			} catch (InvalidStateException $e) {
				$result = 'throws';
			} finally {
				restore_error_handler();
			}

			return $result;
		};
		$form = new ParitySubmittedForm($httpData);
		$form->addText('n')->addRule(Form::Integer)->addRule(static function () use ($form, $attempt, &$seen): bool {
			$seen['rule, hasErrors() ' . ($form->hasErrors() ? 'true' : 'false')] = $attempt($form);

			return true;
		}, 'x');
		$form->addSubmit('save');
		$form->onValidate[] = static function (Form $form) use ($attempt, &$seen): void {
			$seen['onValidate, isValid() ' . ($form->isValid() ? 'true' : 'false')] = $attempt($form);
			$seen['onValidate, hasErrors() ' . ($form->hasErrors() ? 'true' : 'false')] = $attempt($form);
			$seen['onValidate, isSuccess() ' . ($form->isSuccess() ? 'true' : 'false')] = $attempt($form);
			$seen['onValidate, control hasErrors() ' . ($form['n']->hasErrors() ? 'true' : 'false')] = $attempt($form);
		};
		$form->onError[] = static function (Form $form) use (&$seen): void {
			$seen['onError, hasErrors()'] = $form->hasErrors() ? 'true' : 'false';
		};
		$form->onSuccess[] = static function (): void {
		};
		$form->fireEvents();

		return $seen;
	}

	/**
	 * @param array<mixed>|object $values
	 * @return array{values: array<mixed>, deprecated: bool}
	 */
	public static function defaultsFrom($values): array
	{
		$form = new Form();
		$form->addText('count');
		$form->addText('hidden');
		$deprecated = false;
		set_error_handler(static function () use (&$deprecated): bool {
			$deprecated = true;

			return true;
		}, E_USER_DEPRECATED);
		try {
			$form->setDefaults($values);
		} finally {
			restore_error_handler();
		}

		return ['values' => $form->getValues('array'), 'deprecated' => $deprecated];
	}

	/**
	 * @return array{string, mixed}
	 */
	public static function uncheckedChoice(bool $checked, string $key): array
	{
		$form = new Form();
		$select = $form->addSelect('size', null, ['a' => 'A']);
		$select->checkDefaultValue($checked);
		try {
			$select->setDefaultValue($key);
		} catch (Throwable $e) {
			return [get_class($e), null];
		}

		return ['written', $select->getValue()];
	}

}
