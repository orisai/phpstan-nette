<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\Tags;

/**
 * @orisai-nette-component-scope parent read
 */
final class NoComponent
{

	/**
	 * @orisai-nette-component-generic
	 */
	public function method(): void
	{
	}

}
