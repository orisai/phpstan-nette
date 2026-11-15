<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Runtime;

// Analysis-only stand-ins the template prologue uses for the variables PHP code assigns on some paths only. Never
// executed.
final class PathVariables
{

	public const MARKER = "\u{29F}_pathVars";

	public const MAYBE_PREFIX = 'm:';

	public const LATE_PREFIX = 'l:';

	public const OPEN_KEY = 'o';

	private function __construct()
	{
	}

	/**
	 * @param array<string, string> $reasons
	 */
	public static function mark(array $reasons): void
	{
	}

	public static function possiblyAssigned(): bool
	{
		return true;
	}

	/**
	 * @return mixed
	 */
	public static function value()
	{
		return null;
	}

}
