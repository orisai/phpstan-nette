<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function OriPhpstan\Nette\Forms\Testing\assertComponent;

final class Names
{

	private const NAME = 'a';

	private const SUF = 'x';

	public function n01(): void
	{
		$form = new AppForm();
		$form->addText('a');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function n02(): void
	{
		$form = new AppForm();
		$form->addText(self::NAME);
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function n03(): void
	{
		$form = new AppForm();
		$form->addText('pre_' . self::SUF);
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  pre_x: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function n04(string $name): void
	{
		$form = new AppForm();
		$form->addText($name);
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  ...<IComponent>,
			}
			OUTPUT);
	}

	/** @param list<string> $names */
	public function n05(array $names): void
	{
		$form = new AppForm();
		foreach ($names as $i) {
			$form->addText("f_$i");
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  ...<IComponent>,
			}
			OUTPUT);
	}

	public function n06(bool $flag): void
	{
		$form = new AppForm();
		$name = 'a';
		if ($flag) {
			$name = 'b';
		}
		$form->addText($name);
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function n07(bool $flag): void
	{
		$form = new AppForm();
		$name = 'a';
		if ($flag) {
			foreach (['b'] as $name) {
			}
		}
		$form->addText($name);
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

}
