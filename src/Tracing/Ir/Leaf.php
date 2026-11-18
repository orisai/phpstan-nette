<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

use PhpParser\Node as AstNode;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use function is_array;

// A statement a domain recognizer may read an effect off; the calls it contains precede it in the program.
final class Leaf implements Node
{

	private Stmt $stmt;

	/** @var list<Assign|AssignRef|AssignOp>|null */
	private ?array $assignments = null;

	/** @var list<Expr>|null */
	private ?array $created = null;

	public function __construct(Stmt $stmt)
	{
		$this->stmt = $stmt;
	}

	public function getStmt(): Stmt
	{
		return $this->stmt;
	}

	// The callables the statement creates.

	/**
	 * @return list<Expr>
	 */
	public function getCreated(): array
	{
		return $this->created ??= CallableCreation::in([$this->stmt]);
	}

	// The assignments of an expression statement or a `return`, in the order they complete, inner first, outside
	// closures.

	/**
	 * @return list<Assign|AssignRef|AssignOp>
	 */
	public function getAssignments(): array
	{
		if ($this->assignments !== null) {
			return $this->assignments;
		}

		$found = [];
		if (($this->stmt instanceof Expression || $this->stmt instanceof Return_) && $this->stmt->expr !== null) {
			self::collect($this->stmt->expr, $found);
		}

		return $this->assignments = $found;
	}

	/**
	 * @param list<Assign|AssignRef|AssignOp> $found
	 */
	private static function collect(AstNode $node, array &$found): void
	{
		if ($node instanceof Closure || $node instanceof ArrowFunction || $node instanceof ClassLike) {
			return;
		}

		foreach ($node->getSubNodeNames() as $name) {
			// @phpstan-ignore property.dynamicName
			$sub = $node->$name;
			foreach (is_array($sub) ? $sub : [$sub] as $child) {
				if ($child instanceof AstNode) {
					self::collect($child, $found);
				}
			}
		}

		if ($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp) {
			$found[] = $node;
		}
	}

}
