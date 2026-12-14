<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Form;
use function PHPStan\dumpType;

class PropertyFormVisibilityHeldForm extends Form
{

}

/**
 * The private row with public and protected properties: a public one stays open, a protected one reads as written.
 */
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
