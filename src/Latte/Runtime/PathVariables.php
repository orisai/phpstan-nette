<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Runtime;

/** Analysis-only stand-ins the template prologue uses for the variables PHP code assigns on some paths only. */
final class PathVariables
{

	public const VALUES = "\u{29F}_pathValues";

	/** Prefix of one local per reason, a constant string each, so the prologue stays one statement per variable. */
	public const MAYBE_PREFIX = "\u{29F}_pathMaybe_";

	public const LATE_PREFIX = "\u{29F}_pathLate_";

	public const OPEN_KEY = "\u{29F}_pathOpen";

	private function __construct()
	{
	}

	public static function mark(string ...$reasons): void
	{
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function values(): array
	{
		return []; // @codeCoverageIgnore analysis-only stand-in, never executed
	}

}
