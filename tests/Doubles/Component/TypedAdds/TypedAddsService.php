<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\TypedAdds;

use Nette\Application\UI\Control;

final class TypedAddsService
{

	/**
	 * @param mixed $target
	 */
	public function addThroughUntyped($target): void
	{
		$target->addComponent(new Control(), 'outside');
	}

}
