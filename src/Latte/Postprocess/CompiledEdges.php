<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\PathPattern;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\PrettyPrinter\Standard;
use function array_pop;
use function assert;
use function count;

/**
 * The statements a compiled template includes files and renders blocks by, with the arguments as compiled.
 *
 * @phpstan-type Edge array{method: ClassMethod, statement: Stmt, line: int, tag: string, name: Node, args: array<Node>}
 */
final class CompiledEdges
{

	private const BLOCK = 'block';

	private const ANALYZED = 'analyzed';

	/** @var array<int, Edge> */
	private array $edges;

	/**
	 * @param array<int, Edge> $edges
	 */
	private function __construct(array $edges)
	{
		$this->edges = $edges;
	}

	/**
	 * @param array<string, ClassMethod> $methods
	 */
	public static function of(array $methods): self
	{
		$edges = [];
		foreach ($methods as $method) {
			$visitor = new class extends NodeVisitorAbstract {

				/** @var list<array{Stmt, Node}> */
				public array $calls = [];

				/** @var list<Stmt> */
				private array $statements = [];

				public function enterNode(Node $node)
				{
					if ($node instanceof Stmt) {
						$this->statements[] = $node;
					} elseif (
						(
							$node instanceof MethodCall
							|| $node instanceof StaticCall
						)
						&& $this->statements !== []
					) {
						$this->calls[] = [$this->statements[count($this->statements) - 1], $node];
					}

					return null;
				}

				public function leaveNode(Node $node)
				{
					if ($node instanceof Stmt) {
						array_pop($this->statements);
					}

					return null;
				}

			};
			$traverser = new NodeTraverser();
			$traverser->addVisitor($visitor);
			$traverser->traverse($method->stmts ?? []);
			foreach ($visitor->calls as [$statement, $call]) {
				$edge = self::read($call);
				if ($edge !== null) {
					$edges[] = ['method' => $method, 'statement' => $statement, 'line' => $call->getStartLine()] + $edge;
				}
			}
		}

		return new self($edges);
	}

	/**
	 * Takes the statement including the file of the site, so that a repeated site gets the next one.
	 *
	 * @return array{method: ClassMethod, statement: Stmt, arguments: array<string, Expr>}|null
	 */
	public function takeFile(IncludeTarget $site): ?array
	{
		foreach ($this->edges as $i => $edge) {
			if (
				$edge['line'] !== $site->getLatteLine()
				|| $edge['tag'] !== $site->getTag()
				|| !self::isTarget($edge['name'], $site)
			) {
				continue;
			}

			unset($this->edges[$i]);

			return [
				'method' => $edge['method'],
				'statement' => $edge['statement'],
				'arguments' => $edge['args'] === [] ? $this->analyzedArguments($site) : self::namedArguments(
					$edge['args'][0],
				),
			];
		}

		return null;
	}

	/**
	 * The named arguments the template analyses on the line of the site, those of a layout and of an embed.
	 *
	 * @return array<string, Expr>
	 */
	public function analyzedArguments(IncludeTarget $site): array
	{
		foreach ($this->edges as $i => $edge) {
			if ($edge['tag'] === self::ANALYZED && $edge['line'] === $site->getLatteLine()) {
				unset($this->edges[$i]);

				return self::namedArguments($edge['name']);
			}
		}

		return [];
	}

	/**
	 * Takes the statement of the method rendering the block of the site.
	 *
	 * @param string $blockMethod the method of the block, which a block of the same file is rendered by
	 * @return array{statement: Stmt, args: array<Node>}|null no arguments for a block of another file
	 */
	public function takeBlock(ClassMethod $method, IncludeTarget $site, string $blockMethod): ?array
	{
		foreach ($this->edges as $i => $edge) {
			if (
				$edge['method'] !== $method
				|| $edge['line'] !== $site->getLatteLine()
				|| $edge['tag'] !== self::BLOCK
			) {
				continue;
			}

			$isOwn = $edge['name'] instanceof Identifier && $edge['name']->toString() === $blockMethod;
			if ($isOwn || ($edge['name'] instanceof String_ && $edge['name']->value === $site->getRawTarget())) {
				unset($this->edges[$i]);

				return ['statement' => $edge['statement'], 'args' => $isOwn ? $edge['args'] : []];
			}
		}

		return null;
	}

	/**
	 * @return array{tag: string, name: Node, args: array<Node>}|null
	 */
	private static function read(Node $call): ?array
	{
		if (!$call instanceof MethodCall && !$call instanceof StaticCall) {
			return null; // @codeCoverageIgnore only calls are collected
		}

		if (!$call->name instanceof Identifier) {
			return null;
		}

		$method = $call->name->toString();
		$first = $call->args[0] ?? null;
		$value = $first instanceof Arg ? $first->value : null;
		if ($call instanceof StaticCall) {
			if (!$call->class instanceof Name || $call->class->toString() !== Helpers::class || $value === null) {
				return null;
			}

			return $method === 'embedTemplate' || $method === self::ANALYZED
				? ['tag' => $method === self::ANALYZED ? self::ANALYZED : 'embed', 'name' => $value, 'args' => []]
				: null;
		}

		if (!$call->var instanceof Variable || $call->var->name !== 'this') {
			return null;
		}

		if ($method === 'createTemplate') {
			$relation = $call->args[2] ?? null;

			return $value !== null && $relation instanceof Arg && $relation->value instanceof String_
				? ['tag' => $relation->value->value, 'name' => $value, 'args' => [$call->args[1]]]
				: null;
		}

		return $method === 'renderBlock' && $value !== null
			? ['tag' => self::BLOCK, 'name' => $value, 'args' => []]
			: ['tag' => self::BLOCK, 'name' => $call->name, 'args' => $call->args];
	}

	private static function isTarget(Node $name, IncludeTarget $site): bool
	{
		if (!$name instanceof Expr) {
			return false; // @codeCoverageIgnore the name of a file is an expression
		}

		if ($name instanceof String_) {
			return $name->value === $site->getRawTarget();
		}

		$patterns = PathPattern::ofExpression((new Standard())->prettyPrintExpr($name));

		return PathPattern::exact($patterns) === $site->getRawTarget() || $patterns === $site->getPatterns();
	}

	/**
	 * @return array<string, Expr>
	 */
	private static function namedArguments(Node $arguments): array
	{
		$arguments = $arguments instanceof Arg ? $arguments->value : $arguments;
		$array = $arguments instanceof Plus ? $arguments->left : $arguments;
		$named = [];
		foreach ($array instanceof Array_ ? $array->items : [] as $item) {
			if ($item->key instanceof String_) {
				$named[$item->key->value] = self::copy($item->value);
			}
		}

		return $named;
	}

	/**
	 * Whether a block argument is read from an unpacked array or one of a computed key.
	 */
	public static function isUnpacked(Expr $argument): bool
	{
		return $argument instanceof StaticCall
			&& $argument->name instanceof Identifier
			&& $argument->name->toString() === 'blockArgument';
	}

	public static function copy(Expr $expr): Expr
	{
		$traverser = new NodeTraverser();
		$traverser->addVisitor(new class extends NodeVisitorAbstract {

			public function enterNode(Node $node): Node
			{
				return clone $node;
			}

		});
		$copy = $traverser->traverse([$expr])[0];
		assert($copy instanceof Expr);

		return $copy;
	}

}
