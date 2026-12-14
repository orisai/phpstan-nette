<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert;

use Nette\Forms\Controls\TextInput;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function OriPhpstan\Nette\Forms\Testing\assertComponent;
use function OriPhpstan\Nette\Forms\Testing\assertFormValues;

final class NumericNames
{

	public function d01(): void
	{
		$form = new AppForm();
		$form->addText('1');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  1: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
		assertFormValues($form, 'Nette\Utils\ArrayHash{1: string}');
	}

	public function d02(): void
	{
		$form = new AppForm();
		$form->addText('b');
		$form->addText('0');
		$form->addText('01');
		$form->addText('1e3');
		$form->addInteger('10');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  0: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  01: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  10: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, int|string|null>,
			  1e3: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  b: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
		assertFormValues($form, 'Nette\Utils\ArrayHash{b: string, 0: string, 01: string, 1e3: string, 10: int|string|null}');
	}

	public function d04(): void
	{
		$form = new AppForm();
		$form[1] = new TextInput();
		$form['2'] = new TextInput();
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  1: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  2: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function d05(): void
	{
		$form = new AppForm();
		$box = $form->addContainer('2');
		$box->addText('3');
		$box->addText('a');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  2: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			    3: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			    a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  },
			}
			OUTPUT);
		assertFormValues($form, 'Nette\Utils\ArrayHash{2: Nette\Utils\ArrayHash{3: string, a: string}}');
	}

	public function d06(bool $flag): void
	{
		$form = new AppForm();
		if ($flag) {
			$form->addText('7');
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  7?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

}
