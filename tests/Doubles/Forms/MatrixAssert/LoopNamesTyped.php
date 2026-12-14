<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function array_merge;
use function OriPhpstan\Nette\Forms\Testing\assertComponent;
use function OriPhpstan\Nette\Forms\Testing\assertFormValues;

final class LoopNamesTyped
{

	private const MORE = ['c' => 'C'];

	public function t01(bool $flag): void
	{
		$form = new AppForm();
		$names = ['a' => 'A', 'b' => 'B'];
		$names['c'] = 'C';
		if ($flag) {
			$names['d'] = 'D';
		}
		foreach ($names as $name => $label) {
			$form->addText($name, $label);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  c: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  d?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
		assertFormValues($form, 'Nette\Utils\ArrayHash{a: string, b: string, c: string, d: string|null}');
	}

	public function t02(): void
	{
		$form = new AppForm();
		$names = ['a' => 'A', 'b' => 'B', 'c' => 'C'];
		unset($names['b']);
		foreach ($names as $name => $label) {
			$form->addText($name, $label);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  c: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function t03(): void
	{
		$form = new AppForm();
		foreach (array_merge(['a' => 'A'], self::MORE) as $name => $label) {
			$form->addText($name, $label);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  c: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function t04(): void
	{
		$form = new AppForm();
		$first = ['a', 'b'];
		$second = ['c'];
		foreach ([...$first, ...$second] as $name) {
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  c: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function t05(bool $flag): void
	{
		$form = new AppForm();
		$names = ['a', 'b'];
		if ($flag) {
			$names[] = 'c';
		}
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
		assertFormValues($form, 'Nette\Utils\ArrayHash{a: string, b: string, c: string|null}');
	}

	public function t06(bool $flag): void
	{
		$form = new AppForm();
		$names = ['a', 'b'];
		if ($flag) {
			$names[] = 'c';
		}
		foreach ($names as &$name) {
			$name .= '_x';
		}
		unset($name);
		foreach ($names as $name) {
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  ...<IComponent>,
			}
			OUTPUT);
	}

	public function t07(string $other): void
	{
		$form = new AppForm();
		$names = ['a', 'b'];
		$names[] = $other;
		foreach ($names as $name) {
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  ...<IComponent>,
			}
			OUTPUT);
	}

	public function t08(): void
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

	/**
	 * @param list<string> $names
	 */
	private function touch(array $names): void
	{
	}

}
