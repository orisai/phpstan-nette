<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Nette\Application\UI\Form;
use function PHPStan\Testing\assertType;

// The type of a read an add before it proves, on a form handed in: a write in a closure body and unset() of another
// variable leave the form the add was made on; a by-reference capture called in between does not.
final class ReadPointEffects
{

	public function closureBody(Form $form): void
	{
		$form->addText('d');
		$form->onSuccess[] = function (): void {
			$form = null;
		};
		assertType('Nette\Forms\Controls\TextInput', $form['d']);
	}

	public function unsetOther(Form $form, int $tmp): void
	{
		$form->addText('f');
		unset($tmp);
		assertType('Nette\ComponentModel\IComponent', $form['f']);
	}

	public function byReference(Form $form): void
	{
		$replace = function () use (&$form): void {
			$form = new Form();
		};
		$form->addText('a');
		$replace();
		assertType('Nette\ComponentModel\IComponent', $form['a']);
	}

}
