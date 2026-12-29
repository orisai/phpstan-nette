<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

/**
 * What is done with what is inside a component, as `@orisai-nette-component-scope` names it.
 */
final class Action
{

	public const ADD = 'add';

	public const REMOVE = 'remove';

	public const CHANGE = 'change';

	public const WRITE = 'write';

	public const READ = 'read';

	public const HANDLE = 'handle';

	public const ANY = 'any';

	private function __construct()
	{
	}

}
