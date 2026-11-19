<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures;

use Closure;
use Kdyby\Replicator\Container as Replicator;
use Nette\Forms\Container;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Form;
use Nette\InvalidStateException;
use function array_keys;
use function array_map;
use function assert;
use function iterator_to_array;
use function restore_error_handler;
use function set_error_handler;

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

}
