<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use function OriPhpstan\Nette\Forms\Testing\assertComponent;

final class FormAdds
{

	public function declaredReturnType(): void
	{
		$form = new FormAddsForm();
		$form->addThing('a');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormAddsForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function nameParameterIsNotArgumentZero(): void
	{
		$form = new FormAddsForm();
		$form->addLabelled('Label', 'city');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormAddsForm{
			  city: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function classFromTagWhenNothingIsReturned(): void
	{
		$form = new FormAddsForm();
		$form->addAttached('note');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormAddsForm{
			  note: Nette\Forms\Controls\TextArea<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * The class operand and the declared return type are two sources of ONE thing: naming the class
	 * the method already returns may not resolve to anything the omission does not.
	 */
	public function explicitClassMatchesDeclaredReturn(): void
	{
		$form = new FormAddsForm();
		$form->addRedundantlyClassed('a');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormAddsForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/** An add method under a name no tag covers is read from its body. */
	public function anUntaggedAddMethodIsReadFromItsBody(): void
	{
		$form = new FormAddsForm();
		$form->attachThing('ghost');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormAddsForm{
			  ghost: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function repeatedTagAddsBoth(): void
	{
		$form = new FormAddsForm();
		$form->addPair('one', 'two');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormAddsForm{
			  one: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  two: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			}
			OUTPUT);
	}

	/** A registrar declaring `: void` adds what its body adds. */
	public function anUnannotatedVoidRegistrarIsPresent(): void
	{
		$form = new FormAddsForm();
		$form->addByOffset('slot');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormAddsForm{
			  slot: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/** The same body registering under a name argument 0 does not carry: the body adds under the name it is handed. */
	public function aVoidRegistrarAddsUnderTheNameItIsHanded(): void
	{
		$form = new FormAddsForm();
		$form->addLabelledByOffset('Label', 'city');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormAddsForm{
			  city: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * The other side of the same reading, and the one that keeps a name blocklist from growing: an
	 * add* name on a container whose body registers nothing records nothing, and the shape stays
	 * CLOSED. Nette's own addError() and addGroup() are inert here for that reason and not because
	 * they are listed anywhere.
	 */
	public function anAddNameRegisteringNothingStaysClosed(): void
	{
		$form = new FormAddsForm();
		$form->addText('real');
		$form->addComplaint('boom');
		$form->addError('boom');
		$form->addGroup('grp');
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormAddsForm{
			  real: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function nonConstantNameDegrades(string $dynamic): void
	{
		$form = new FormAddsForm();
		$form->addLabelled('Label', $dynamic);
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\FormAddsForm{
			  ...<IComponent>,
			}
			OUTPUT);
	}

}
