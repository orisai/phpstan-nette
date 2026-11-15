<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Summary;

use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use function array_key_exists;
use function spl_object_id;

// One parse per file and one summary per method body for a tracing pass; the parsed nodes are kept, so a node
// identity names the same file and method for as long as the summaries live.
final class MethodSummaries
{

	private Parser $parser;

	/** @var array<string, array<int, ClassMethod>> */
	private array $methodNodesByFile = [];

	/** @var array<int, MethodSummary> */
	private array $summaries = [];

	public function __construct(Parser $parser)
	{
		$this->parser = $parser;
	}

	/**
	 * @return array<int, ClassMethod>
	 */
	public function methodNodesByLine(string $file): array
	{
		if (array_key_exists($file, $this->methodNodesByFile)) {
			return $this->methodNodesByFile[$file];
		}

		$index = [];
		foreach ((new NodeFinder())->findInstanceOf($this->parser->parseFile($file), ClassMethod::class) as $method) {
			$index[$method->getStartLine()] = $method;
		}

		return $this->methodNodesByFile[$file] = $index;
	}

	/**
	 * @param ClassMethod|Closure|ArrowFunction $node
	 */
	public function of($node): MethodSummary
	{
		return $this->summaries[spl_object_id($node)] ??= SummaryBuilder::build($node);
	}

}
