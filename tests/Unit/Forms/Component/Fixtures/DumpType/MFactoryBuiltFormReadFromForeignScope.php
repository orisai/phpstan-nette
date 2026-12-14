<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\FactoryBuiltEditForm;
use function PHPStan\dumpType;

/**
 * A form built in another class's method and read here: a container takes the builder receiver's class, and an offset
 * keyed by a union of literal names is the union of those children.
 */
final class MFactoryBuiltFormReadFromForeignScope
{

	public function read(FactoryBuiltEditForm $builder): void
	{
		$form = $builder->createForm();
		dumpType($form['box']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{inner: string}

		foreach (['first', 'second'] as $name) {
			dumpType($form[$name]); // => Nette\Forms\Controls\Checkbox
			dumpType($form[$name]->getControlPart()); // => Nette\Utils\Html
		}
	}

}
