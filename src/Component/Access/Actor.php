<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

/**
 * Who acts on a component, as `@orisai-nette-component-scope` names it.
 */
final class Actor
{

	public const PARENT = 'parent';

	public const SUBCLASS = 'subclass';

	public const ANYONE = 'anyone';

	private function __construct()
	{
	}

}
