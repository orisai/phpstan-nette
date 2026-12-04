<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Closure;
use Nette\Application\UI\Form;
use function PHPStan\Testing\assertType;

// A read in a closure of a constant expression (PHP 8.5: a property default, a parameter default) is proved by the adds
// before it in that closure's own statements; a read in a method of an anonymous class by the adds of that method, never
// by those of the statement creating the class.
final class ReadPointDeclarations
{

	public Closure $build = static function (Form $form): void {
		$form->addSelect('a');
		assertType('Nette\Forms\Controls\SelectBox', $form['a']);
	};

	public function parameterDefault(
		Closure $build = static function (Form $form): void {
			$form->addText('b');
			assertType('Nette\Forms\Controls\TextInput', $form['b']);
		}
	): void
	{
	}

	public function anonymousClass(Form $form): void
	{
		$form->addText('c');
		$reader = new class {

			public function read(Form $form): void
			{
				assertType('Nette\ComponentModel\IComponent', $form['c']);
				$form->addCheckbox('d');
				assertType('Nette\Forms\Controls\Checkbox', $form['d']);
			}

		};
		$reader->read(new Form());
	}

}
