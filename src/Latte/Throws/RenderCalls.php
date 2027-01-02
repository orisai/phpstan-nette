<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Throws;

use OriPhpstan\Nette\Latte\Postprocess\Eliminator\BlockDispatchEliminator;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\NodeFinder;
use function in_array;
use function is_int;
use function ltrim;
use function spl_object_id;
use function strtolower;

/**
 * The places a compiled template renders its blocks and other templates at, each with whether a `{try}` is around it.
 *
 * @phpstan-type RenderCall array{kind: self::*, target: string|null, method: string, line: int, caught: bool, layer: int|null}
 */
final class RenderCalls
{

	/** Its target is the method of a block of the template. */
	public const METHOD = 'method';

	/** Its target is the name of a block. */
	public const BLOCK = 'block';

	/** Its target is a file as written, null for a computed one. */
	public const FILE = 'file';

	public const SNIPPET_LAYER = 'snippet';

	/** @var list<RenderCall> */
	private array $calls = [];

	/** @var array<string, array{int|string, string}> method => layer and name of the block */
	private array $blocks = [];

	/**
	 * @param array<Stmt> $stmts
	 */
	public function __construct(array $stmts)
	{
		$class = (new NodeFinder())->findFirstInstanceOf($stmts, Class_::class);
		if ($class === null) {
			return;
		}

		$this->readBlocks($class);
		foreach ($class->getMethods() as $method) {
			$this->read($method);
		}
	}

	/**
	 * @return list<RenderCall>
	 */
	public function getCalls(): array
	{
		return $this->calls;
	}

	/**
	 * @return array{int|string, string}|null the layer and the name, null for a block of a computed name
	 */
	public function getBlock(string $method): ?array
	{
		return $this->blocks[$method] ?? null;
	}

	/**
	 * @return list<string>
	 */
	public function methodsOf(string $block): array
	{
		$methods = [];
		foreach ($this->blocks as $method => [$layer, $name]) {
			if ($name === $block && $layer !== self::SNIPPET_LAYER) {
				$methods[] = $method;
			}
		}

		return $methods;
	}

	private function readBlocks(Class_ $class): void
	{
		foreach ($class->getConstants() as $constants) {
			foreach ($constants->consts as $const) {
				if (
					!in_array($const->name->toString(), ['Blocks', 'BLOCKS'], true)
					|| !$const->value instanceof Array_
				) {
					continue;
				}

				$next = 0;
				foreach ($const->value->items as $item) {
					$layer = $item->key instanceof Int_ || $item->key instanceof String_ ? $item->key->value : $next++;
					foreach ($item->value instanceof Array_ ? $item->value->items : [] as $block) {
						$method = $block->value instanceof Array_
							? $block->value->items[0]->value ?? null
							: $block->value;
						if (
							$method instanceof String_
							&& ($block->key instanceof String_ || $block->key instanceof Int_)
						) {
							$this->blocks[$method->value] = [$layer, (string) $block->key->value];
						}
					}
				}
			}
		}
	}

	private function read(ClassMethod $method): void
	{
		$finder = new NodeFinder();
		$isCall = static fn (Node $node): bool => $node instanceof MethodCall || $node instanceof StaticCall;
		$caught = [];
		foreach ($finder->findInstanceOf([$method], TryCatch::class) as $try) {
			foreach (self::catchesAll($try) ? $finder->find($try->stmts, $isCall) : [] as $call) {
				$caught[spl_object_id($call)] = true;
			}
		}

		foreach ($finder->find([$method], $isCall) as $call) {
			if ($call instanceof MethodCall || $call instanceof StaticCall) {
				$this->readCall($call, $method->name->toString(), isset($caught[spl_object_id($call)]));
			}
		}
	}

	/**
	 * @param MethodCall|StaticCall $call
	 */
	private function readCall(Expr $call, string $method, bool $caught): void
	{
		if (!$call->name instanceof Identifier) {
			return;
		}

		$name = $call->name->toString();
		$first = $call->args[0] ?? null;
		$argument = $first instanceof Arg ? $first->value : null;
		$literal = $argument instanceof String_ ? $argument->value : null;
		if ($call instanceof StaticCall) {
			if (
				$name === 'embedTemplate'
				&& $call->class instanceof Name
				&& ltrim($call->class->toString(), '\\') === Helpers::class
			) {
				$layer = $call->getAttribute(BlockDispatchEliminator::EMBED_LAYER);
				$this->add(self::FILE, $literal, $method, $call, $caught, $layer);
			}

			return;
		}

		if (!$call->var instanceof Variable || $call->var->name !== 'this') {
			return;
		}

		if ($name === 'createTemplate') {
			$this->add(self::FILE, $literal, $method, $call, $caught);
		} elseif (in_array($name, ['renderBlock', 'renderBlockParent'], true)) {
			if ($literal !== null) {
				$this->add(self::BLOCK, $literal, $method, $call, $caught);
			}
		} elseif ($name === 'addBlock') {
			foreach (self::registered($call) as $registered) {
				$this->add(self::METHOD, $registered, $method, $call, $caught);
			}
		} elseif (isset($this->blocks[$name])) {
			$this->add(self::METHOD, $name, $method, $call, $caught);
		}
	}

	/**
	 * @param self::* $kind
	 * @param mixed $layer
	 */
	private function add(
		string $kind,
		?string $target,
		string $method,
		Expr $call,
		bool $caught,
		$layer = null
	): void
	{
		$this->calls[] = [
			'kind' => $kind,
			'target' => $target,
			'method' => $method,
			'line' => $call->getStartLine(),
			'caught' => $caught,
			'layer' => is_int($layer) ? $layer : null,
		];
	}

	/**
	 * The methods addBlock() registers for the block of a computed name rendered next.
	 *
	 * @return list<string>
	 */
	private static function registered(MethodCall $call): array
	{
		$methods = [];
		foreach ((new NodeFinder())->findInstanceOf($call->args, MethodCall::class) as $callable) {
			if ($callable->isPartialFunctionApplication() && $callable->name instanceof Identifier) {
				$methods[] = $callable->name->toString();
			}
		}

		foreach ((new NodeFinder())->findInstanceOf($call->args, Array_::class) as $callable) {
			$object = $callable->items[0]->value ?? null;
			$method = $callable->items[1]->value ?? null;
			if ($object instanceof Variable && $object->name === 'this' && $method instanceof String_) {
				$methods[] = $method->value;
			}
		}

		return $methods;
	}

	private static function catchesAll(TryCatch $try): bool
	{
		foreach ($try->catches as $catch) {
			foreach ($catch->types as $type) {
				if (strtolower(ltrim($type->toString(), '\\')) === 'throwable') {
					return true;
				}
			}
		}

		return false;
	}

}
