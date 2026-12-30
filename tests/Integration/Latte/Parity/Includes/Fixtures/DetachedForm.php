<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Includes\Fixtures;

use Nette\Application\UI\Form;

/** A form rendered without the field of its signal. */
final class DetachedForm extends Form
{

	protected function beforeRender(): void
	{
	}

}
