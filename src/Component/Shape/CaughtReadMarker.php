<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;
use function array_merge;
use function is_array;

final class CaughtReadMarker extends NodeVisitorAbstract
{

	/** @var list<Catch_> */
	private array $catches;

	/**
	 * @param list<Catch_> $catches
	 */
	public function __construct(array $catches)
	{
		$this->catches = $catches;
	}

	public function enterNode(Node $node): ?int
	{
		if ($node instanceof FunctionLike || $node instanceof ClassLike) {
			return NodeVisitor::DONT_TRAVERSE_CHILDREN;
		}

		if ($node instanceof ArrayDimFetch || $node instanceof MethodCall || $node instanceof StaticCall) {
			$known = $node->getAttribute(CaughtReadNodeVisitor::ATTRIBUTE);
			$node->setAttribute(
				CaughtReadNodeVisitor::ATTRIBUTE,
				is_array($known) ? array_merge($known, $this->catches) : $this->catches,
			);
		}

		return null;
	}

}
