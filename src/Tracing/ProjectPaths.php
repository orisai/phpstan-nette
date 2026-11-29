<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing;

// The first-party code of every domain: the paths of the configuration, never the paths one run names on the command
// line, so a run over a few files draws the line where a whole-project run does; excludePaths stay inside it.

/**
 * @internal
 */
final class ProjectPaths
{

	/** @var list<string> */
	private array $paths;

	/**
	 * @param list<string> $paths
	 */
	public function __construct(array $paths)
	{
		$this->paths = $paths;
	}

	/**
	 * @return list<string>
	 */
	public function firstParty(): array
	{
		return $this->paths;
	}

}
