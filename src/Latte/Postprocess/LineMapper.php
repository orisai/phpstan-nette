<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use function array_pop;
use function count;
use function explode;
use function preg_match;
use function strncmp;
use function trim;

final class LineMapper
{

	/** The `{block name} on line N` doc comment Latte puts above every block method. */
	private const BLOCK_DOC_PATTERN = '~^\s*/\*\* \S.* on line (?<line>\d+) \*/$~';

	/** A node the passes wrote, not the compiler, with a line given to it. */
	public const WRITTEN_ATTRIBUTE = 'latte.written';

	private string $markerPattern;

	public function __construct(string $markerPattern)
	{
		$this->markerPattern = $markerPattern;
	}

	/**
	 * @return array<int, int>
	 */
	public function buildMap(string $phpSource): array
	{
		$map = [];
		$marked = [];
		$blockDocs = [];
		$lines = explode("\n", $phpSource);
		$current = 1;
		foreach ($lines as $index => $lineText) {
			$generatedLine = $index + 1;
			if (preg_match($this->markerPattern, $lineText, $m) === 1) {
				$current = (int) $m['line'];
				$marked[$generatedLine] = true;
			} elseif (preg_match(self::BLOCK_DOC_PATTERN, $lineText, $m) === 1) {
				$current = (int) $m['line'];
				$marked[$generatedLine] = true;
				$blockDocs[$generatedLine] = true;
			}

			$map[$generatedLine] = $current;
		}

		$next = null;
		for ($generatedLine = count($lines); $generatedLine >= 1; $generatedLine--) {
			if (isset($marked[$generatedLine])) {
				$next = isset($blockDocs[$generatedLine]) ? null : $map[$generatedLine];

				continue;
			}

			// Latte marks a macro's last statement; unmarked echoes are text or marker-less macros of the previous line.
			$trimmed = trim($lines[$generatedLine - 1]);
			if (
				$trimmed === ''
				|| $trimmed[0] === '}'
				|| strncmp($trimmed, 'echo ', 5) === 0
				|| $next === null
				|| $next < $map[$generatedLine]
			) {
				continue;
			}

			$map[$generatedLine] = $next;
		}

		return $map;
	}

	/**
	 * @param array<Node> $nodes
	 * @param array<int, int> $map
	 */
	public function remap(array $nodes, array $map): void
	{
		$traverser = new NodeTraverser();
		$traverser->addVisitor(new class ($map) extends NodeVisitorAbstract {

			/** @var array<int, int> */
			private array $map;

			/**
			 * @param array<int, int> $map
			 */
			public function __construct(array $map)
			{
				$this->map = $map;
			}

			public function enterNode(Node $node): ?Node
			{
				$latteLine = $this->map[$node->getStartLine()] ?? 1;
				$node->setAttribute('startLine', $latteLine);
				$node->setAttribute('endLine', $this->map[$node->getEndLine()] ?? $latteLine);

				return null;
			}

		});
		$traverser->traverse($nodes);
	}

	/**
	 * Gives each node written without a line that of the tag it stands for.
	 *
	 * @param array<Node> $nodes
	 */
	public static function complete(array $nodes): void
	{
		$traverser = new NodeTraverser();
		$traverser->addVisitor(new class extends NodeVisitorAbstract {

			/** @var list<int> */
			private array $parents = [];

			private int $last = 1;

			public function enterNode(Node $node): ?Node
			{
				if ($node->getStartLine() < 1) {
					$line = $node instanceof Stmt || $this->parents === []
						? $this->lineWithin($node) ?? $this->last
						: $this->parents[count($this->parents) - 1];
					$node->setAttribute('startLine', $line);
					$node->setAttribute('endLine', $line);
					$node->setAttribute(LineMapper::WRITTEN_ATTRIBUTE, true);
				}

				$this->last = $node->getStartLine();
				$this->parents[] = $this->last;

				return null;
			}

			public function leaveNode(Node $node): ?Node
			{
				array_pop($this->parents);

				return null;
			}

			private function lineWithin(Node $node): ?int
			{
				$first = (new NodeFinder())->findFirst(
					[$node],
					static fn (Node $inner): bool => $inner->getStartLine() > 0,
				);

				return $first === null ? null : $first->getStartLine();
			}

		});
		$traverser->traverse($nodes);
	}

}
