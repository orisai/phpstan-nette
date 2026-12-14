<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert;

use RuntimeException;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function OriPhpstan\Nette\Forms\Testing\assertComponent;
use function OriPhpstan\Nette\Forms\Testing\assertFormValues;

final class LoopNamesCertain
{

	private const FIELDS = ['street', 'city'];

	public function c01(): void
	{
		$form = new AppForm();
		$this->addAll($form, ['a', 'b']);
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function c02(bool $flag): void
	{
		$form = new AppForm();
		$names = ['x'];
		if ($flag) {
			$names = ['a', 'b'];
		}
		foreach ($names as $name) {
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  x?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function c03(): void
	{
		$form = new AppForm();
		foreach (['a' => 'A', 'b' => 'B', 'a' => 'C'] as $name => $label) {
			$form->addText($name, $label);
		}
		foreach (['1' => 'd', 1 => 'e'] as $name) {
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  e: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function c04(): void
	{
		$form = new AppForm();
		foreach (['a', 'b'] as $name) {
			$this->check($name);
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function c05(): void
	{
		$form = new AppForm();
		try {
			foreach (['a', 'b'] as $name) {
				$this->check($name);
				$form->addText($name);
			}
		} catch (RuntimeException $e) {
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function c06(): void
	{
		$form = new AppForm();
		foreach (['a', 'b'] as $name) {
			if ($name === 'b') {
				throw new RuntimeException();
			}
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function c07(): void
	{
		$form = new AppForm();
		foreach (['home', 'work'] as $kind) {
			$address = $form->addContainer($kind);
			foreach (self::FIELDS as $field) {
				$address->addText($field);
			}
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  home: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			    city: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			    street: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  },
			  work: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			    city: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			    street: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  },
			}
			OUTPUT);
		assertFormValues($form, 'Nette\Utils\ArrayHash{home: Nette\Utils\ArrayHash{street: string, city: string}, work: Nette\Utils\ArrayHash{street: string, city: string}}');
	}

	public function c08(): void
	{
		$form = new AppForm();
		$names = ['a', 'b'];
		foreach ($names as $name) {
			$form->addText($name);
		}
		$names = ['c'];
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  c?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function c09(): void
	{
		$form = new AppForm();
		foreach ([['a', ['A']], ['b', ['B']]] as [$name, [$label]]) {
			$form->addText($name, $label);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function c10(): void
	{
		$form = new AppForm();
		foreach (['a', 'b'] as $name) {
			$form->addText($name);
			$form->addText($name . '_again');
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  a_again: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b_again: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * @param list<string> $names
	 */
	private function addAll(AppForm $form, array $names): void
	{
		foreach ($names as $name) {
			$form->addText($name);
		}
	}

	private function check(string $name): void
	{
		if ($name === '') {
			throw new RuntimeException();
		}
	}

}
