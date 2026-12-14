<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function array_keys;
use function array_map;
use function OriPhpstan\Nette\Forms\Testing\assertComponent;
use function OriPhpstan\Nette\Forms\Testing\assertFormValues;
use function strtoupper;
use function ucfirst;

final class LoopNames
{

	private const PRESETS = [
		'presetAll' => ['All', 'all'],
		'presetYear' => ['Year', 'year'],
	];

	private const FIELDS = ['street', 'city'];

	public function l01(): void
	{
		$form = new AppForm();
		$presets = [
			'presetAll' => [strtoupper('All'), 'all'],
			'presetYear' => [strtoupper('Year'), 'year'],
			'presetClear' => [strtoupper('Clear'), 'clear'],
		];
		foreach ($presets as $presetName => [$caption, $presetKey]) {
			$form->addButton($presetName, $caption)->setHtmlAttribute('data-preset', $presetKey);
		}
		$form->addSubmit('export', 'Export');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  export: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			  presetAll: Nette\Forms\Controls\Button<*any*, string|null>,
			  presetClear: Nette\Forms\Controls\Button<*any*, string|null>,
			  presetYear: Nette\Forms\Controls\Button<*any*, string|null>,
			}
			OUTPUT);
	}

	public function l02(): void
	{
		$form = new AppForm();
		foreach (self::PRESETS as $presetName => [$caption]) {
			$form->addButton($presetName, $caption);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  presetAll: Nette\Forms\Controls\Button<*any*, string|null>,
			  presetYear: Nette\Forms\Controls\Button<*any*, string|null>,
			}
			OUTPUT);
	}

	public function l03(): void
	{
		$form = new AppForm();
		foreach (self::FIELDS as $field) {
			$form->addText($field);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  city: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  street: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
		assertFormValues($form, 'Nette\Utils\ArrayHash{street: string, city: string}');
	}

	public function l04(): void
	{
		$form = new AppForm();
		foreach (['a' => ['A'], 'b' => ['B']] as $name => [$label]) {
			$form->addText($name, $label);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function l05(): void
	{
		$form = new AppForm();
		$names = ['a', 'b'];
		foreach ($names as $name) {
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function l06(bool $flag): void
	{
		$form = new AppForm();
		$form->addText($flag ? 'a' : 'b');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function l07(bool $flag): void
	{
		$form = new AppForm();
		$names = ['a', 'b'];
		if ($flag) { $names[] = 'c'; }
		foreach ($names as $name) {
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  c?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function l08(): void
	{
		$form = new AppForm();
		foreach (array_keys(self::PRESETS) as $name) {
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  presetAll: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  presetYear: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function l09(): void
	{
		$form = new AppForm();
		foreach (['all', 'year'] as $key) {
			$form->addText('preset' . ucfirst($key));
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  presetAll?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  presetYear?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function l10(): void
	{
		$form = new AppForm();
		$kinds = ['home', 'work'];
		foreach ($kinds as $kind) {
			$address = $form->addContainer($kind);
			$address->addText('street');
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  home: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			    street: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  },
			  work: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			    street: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  },
			}
			OUTPUT);
	}

	public function l11(): void
	{
		$form = new AppForm();
		foreach (['home', 'work'] as $kind) {
			$address = $form->addContainer($kind);
			$address->addText('street');
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  home: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			    street: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  },
			  work: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			    street: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  },
			}
			OUTPUT);
		assertFormValues(
			$form,
			'Nette\Utils\ArrayHash{home: Nette\Utils\ArrayHash{street: string}, work: Nette\Utils\ArrayHash{street: string}}',
		);
	}

	public function l12(): void
	{
		$form = new AppForm();
		$none = [];
		foreach ($none as $name) {
			$form->addText($name);
		}
		$form->addText('x');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  x: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/** @param array<string, string> $labels */
	public function l13(array $labels): void
	{
		$form = new AppForm();
		foreach ($labels as $name => $label) {
			$form->addText($name, $label);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  ...<IComponent>,
			}
			OUTPUT);
	}

	public function l14(): void
	{
		$form = new AppForm();
		foreach (['a' => 'A', 'b' => 'skip'] as $name => $label) {
			if ($label === 'skip') {
				continue;
			}
			$form->addText($name, $label);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function l15(): void
	{
		$form = new AppForm();
		$names = ['a', 'b'];
		foreach ($names as &$one) {
			$one .= '_x';
		}
		unset($one);
		foreach ($names as $name) {
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  ...<IComponent>,
			}
			OUTPUT);
	}

	public function l16(): void
	{
		$form = new AppForm();
		$names = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i'];
		foreach ($names as $name) {
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  ...<IComponent>,
			}
			OUTPUT);
	}

	public function l17(): void
	{
		$form = new AppForm();
		foreach ($this->labels() as $name => $label) {
			$form->addText($name, $label);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function l18(): void
	{
		$form = new AppForm();
		foreach ($this->untypedLabels() as $name => $label) {
			$form->addText($name, $label);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  ...<IComponent>,
			}
			OUTPUT);
	}

	public function l19(): void
	{
		$form = new AppForm();
		foreach (array_map(static fn (string $key): string => 'p_' . $key, ['x', 'y']) as $name) {
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  p_x: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  p_y: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function l20(): void
	{
		$form = new AppForm();
		$names = ['a', 'b'];
		$this->touch($names);
		foreach ($names as $name) {
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  ...<IComponent>,
			}
			OUTPUT);
	}

	public function l21(): void
	{
		$form = new AppForm();
		$fields = [['a', 'A'], ['b', 'B']];
		foreach ($fields as [$name, $label]) {
			$form->addText($name, $label);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/** @return array{a: string, b: string} */
	private function labels(): array
	{
		return ['a' => 'A', 'b' => 'B'];
	}

	/** @return array<string, string> */
	private function untypedLabels(): array
	{
		return ['a' => 'A', 'b' => 'B'];
	}

	/** @param list<string> $names */
	private function touch(array &$names): void
	{
		$names[] = 'z';
	}

}
