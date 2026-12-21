<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Target;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\NodeVisitorAbstract;
use function array_pop;
use function array_reverse;
use function array_slice;
use function is_string;

/**
 * The expressions holding an object passed to a call, each with its nearest ancestors.
 */
final class HolderVisitor extends NodeVisitorAbstract
{

	/** @var array<string, true> */
	private array $locals;

	/** @var array<string, true> */
	private array $properties;

	private bool $origin;

	/** @var list<Node> */
	private array $stack = [];

	/** @var list<array{Expr, list<Node>}> */
	private array $uses = [];

	/**
	 * @param array<string, true> $locals
	 * @param array<string, true> $properties
	 */
	public function __construct(array $locals, array $properties, bool $origin)
	{
		$this->locals = $locals;
		$this->properties = $properties;
		$this->origin = $origin;
	}

	public function enterNode(Node $node)
	{
		if (
			$node instanceof Expr
			&& $this->stack !== []
			&& self::isHolder($node, $this->locals, $this->properties, $this->origin)
		) {
			$this->uses[] = [$node, array_reverse(array_slice($this->stack, -3))];
		}

		$this->stack[] = $node;

		return null;
	}

	public function leaveNode(Node $node)
	{
		array_pop($this->stack);

		return null;
	}

	/**
	 * @return list<array{Expr, list<Node>}> each holder with its parent and up to two further ancestors, nearest first
	 */
	public function getUses(): array
	{
		return $this->uses;
	}

	/**
	 * @param array<string, true> $locals
	 * @param array<string, true> $properties
	 */
	public static function isHolder(Expr $expression, array $locals, array $properties, bool $origin): bool
	{
		if ($expression instanceof Variable && is_string($expression->name)) {
			return $origin ? $expression->name === 'this' : isset($locals[$expression->name]);
		}

		$property = self::thisProperty($expression);

		return $property !== null && isset($properties[$property]);
	}

	public static function thisProperty(Expr $expression): ?string
	{
		return $expression instanceof PropertyFetch
			&& $expression->var instanceof Variable
			&& $expression->var->name === 'this'
			&& $expression->name instanceof Identifier
				? $expression->name->toString()
				: null;
	}

}
