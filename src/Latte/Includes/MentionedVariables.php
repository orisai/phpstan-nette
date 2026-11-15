<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use Nette\IOException;
use Nette\Utils\FileSystem;
use function array_key_exists;
use function array_pop;
use function preg_match;
use function preg_match_all;

// The variable names a template can read: every `$name` its source spells and the sources of the templates it
// includes, embeds, imports or extends, transitively - an over-approximation, since a variable is only ever read in
// Latte through `$name`. A template spelling a variable variable, `${…}`, get_defined_vars(), extract() or compact()
// can read anything (null); a dynamic include target is not followed by the analysis, so it reads nothing modelled.
final class MentionedVariables
{

	private const VARIABLE_PATTERN = '~\$([A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)~';

	private const ANY_PATTERN = '~\$\$|\$\{|get_defined_vars|extract\s*\(|compact\s*\(~i';

	private TemplateEdgeIndex $index;

	private LatteUniverse $universe;

	/** @var array<string, array<string, true>|null> */
	private array $closures = [];

	/** @var array<string, array<string, true>|null> */
	private array $sources = [];

	public function __construct(TemplateEdgeIndex $index, LatteUniverse $universe)
	{
		$this->index = $index;
		$this->universe = $universe;
	}

	/**
	 * @return array<string, true>|null
	 */
	public function forTemplate(string $projectRelativePath): ?array
	{
		if (array_key_exists($projectRelativePath, $this->closures)) {
			return $this->closures[$projectRelativePath];
		}

		$names = [];
		$visited = [$projectRelativePath => true];
		$queue = [$projectRelativePath];
		while ($queue !== []) {
			$current = array_pop($queue);
			$own = $this->inSource($current);
			if ($own === null) {
				return $this->closures[$projectRelativePath] = null;
			}

			$names += $own;
			foreach ($this->index->outgoingSites($current) as $site) {
				if ($site->getKind() === IncludeTarget::KIND_DISCOVERY) {
					continue;
				}

				$target = $site->getResolvedPath();
				if ($target !== null && !isset($visited[$target])) {
					$visited[$target] = true;
					$queue[] = $target;
				}
			}
		}

		return $this->closures[$projectRelativePath] = $names;
	}

	/**
	 * @return array<string, true>|null
	 */
	private function inSource(string $projectRelativePath): ?array
	{
		if (array_key_exists($projectRelativePath, $this->sources)) {
			return $this->sources[$projectRelativePath];
		}

		$absolute = $this->universe->absolutePath($projectRelativePath);
		try {
			$source = FileSystem::read($absolute);
		} catch (IOException $e) {
			return $this->sources[$projectRelativePath] = [];
		}

		if (preg_match(self::ANY_PATTERN, $source) === 1) {
			return $this->sources[$projectRelativePath] = null;
		}

		preg_match_all(self::VARIABLE_PATTERN, $source, $matches);
		$names = [];
		foreach ($matches[1] as $name) {
			$names[$name] = true;
		}

		return $this->sources[$projectRelativePath] = $names;
	}

}
