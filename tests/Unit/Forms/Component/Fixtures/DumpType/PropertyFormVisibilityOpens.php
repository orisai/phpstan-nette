<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Form;
use function PHPStan\dumpType;

class PropertyFormVisibilityHeldForm extends Form
{

}

// The same constructor body as the private row, differing only in the properties' visibility. A public property is
// writable by any caller, so it stays open; a protected one of a concrete class in an open project reads as the class
// writes it (design-rulings.md 2026-12-08), the closed project's subclass rows in DumpTypeSubclassClosed.
class PropertyFormVisibilityOpens
{

	public PropertyFormVisibilityHeldForm $publicForm;

	protected PropertyFormVisibilityHeldForm $protectedForm;

	public function __construct()
	{
		$this->publicForm = new PropertyFormVisibilityHeldForm();
		$this->publicForm->addText('name');

		$this->protectedForm = new PropertyFormVisibilityHeldForm();
		$this->protectedForm->addText('name');
	}

	public function go(): void
	{
		dumpType($this->publicForm->getValues()); // => Nette\Utils\ArrayHash{name: string, ...<mixed>}
		dumpType($this->protectedForm->getValues()); // => Nette\Utils\ArrayHash{name: string}
		dumpType($this->publicForm['name']); // => Nette\Forms\Controls\TextInput
	}

}
