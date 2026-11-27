<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use OriPhpstan\Nette\Component\Tracing\TracedComponentChildren;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\AnalysedFileLogRule;
use function array_slice;
use function count;
use function dirname;
use function file_put_contents;
use function getenv;
use function implode;
use function str_replace;
use const FILE_APPEND;
use const LOCK_EX;

/**
 * Appends each component tree the process traced to tree-traces.log beside the analysed-file log of the run.
 *
 * @implements Rule<Node>
 */
final class TreeTraceLogRule implements Rule
{

	public const LOG = 'tree-traces.log';

	private TracedComponentChildren $children;

	private int $logged = 0;

	public function __construct(TracedComponentChildren $children)
	{
		$this->children = $children;
	}

	public function getNodeType(): string
	{
		return Node::class;
	}

	/**
	 * @return list<never>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$traced = $this->children->getTraced();
		$log = getenv(AnalysedFileLogRule::ENV);
		if (count($traced) === $this->logged || $log === false || $log === '') {
			return [];
		}

		$lines = [];
		foreach (array_slice($traced, $this->logged) as $key) {
			$lines[] = str_replace("\0", ' ', $key) . "\n";
		}

		$this->logged = count($traced);
		file_put_contents(dirname($log) . '/' . self::LOG, implode('', $lines), FILE_APPEND | LOCK_EX);

		return [];
	}

}
