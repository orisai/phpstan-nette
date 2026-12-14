<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

/**
 * The first-party code of a spawn whose analysed paths are not its first-party code: the core takes it from %paths%, a
 * test overrides that service.
 */
final class FirstPartyPaths
{

	/**
	 * @param list<string> $paths
	 * @return array<string, array{arguments: array{paths: list<string>}}>
	 */
	public static function services(array $paths): array
	{
		return ['orisai.trace.projectPaths' => ['arguments' => ['paths' => $paths]]];
	}

}
