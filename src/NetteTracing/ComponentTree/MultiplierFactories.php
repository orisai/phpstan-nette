<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use Nette\Application\UI\Multiplier;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\ValueId;
use OriPhpstan\Trace\Dispatch\ArgumentPassing;
use OriPhpstan\Trace\Dispatch\DeclaredClasses;
use OriPhpstan\Trace\Facts\Reason;
use OriPhpstan\Trace\Facts\Tier;
use OriPhpstan\Trace\Facts\VariableEffect;
use OriPhpstan\Trace\Facts\VariableEffects;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Goto_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\UnionType;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use function count;
use function in_array;
use function is_string;

/**
 * Which multipliers a trace creates never get null from their factory, by what the factory declares or returns: each
 * creates the child of any name it is asked for.
 */
final class MultiplierFactories
{

	/** The effects leaving a local the value it has. */
	private const KEEPING = [
		VariableEffect::READ,
		VariableEffect::GUARDED_READ,
		VariableEffect::WRITE_THROUGH,
		VariableEffect::STORE,
		VariableEffect::ANNOTATED,
	];

	private DeclaredClasses $declared;

	private ArgumentPassing $passing;

	/** @var array<string, bool> */
	private array $creating = [];

	/** @var array<string, true> */
	private array $readFiles = [];

	public function __construct(ReflectionProvider $reflectionProvider)
	{
		$this->declared = new DeclaredClasses($reflectionProvider);
		$this->passing = new ArgumentPassing($reflectionProvider);
	}

	public function created(New_ $call, string $id, Frame $frame): void
	{
		if (ValueId::allocatedClass($id) !== Multiplier::class) {
			return;
		}

		$this->creating[$id] = ($this->creating[$id] ?? true) && $this->neverGivesNull($call, $frame);
	}

	/**
	 * @param array<string, true> $ids
	 * @return bool|null null where one of the objects is no multiplier the trace created
	 */
	public function createEveryChild(array $ids): ?bool
	{
		$creates = true;
		foreach ($ids as $id => $_) {
			if (!isset($this->creating[$id])) {
				return null;
			}

			$creates = $creates && $this->creating[$id];
		}

		return $ids === [] ? null : $creates;
	}

	/**
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		$files = $this->declared->getReadFiles();
		foreach ($this->readFiles as $file => $_) {
			$files[] = $file;
		}

		return $files;
	}

	private function neverGivesNull(New_ $call, Frame $frame): bool
	{
		$arg = $call->isPartialFunctionApplication() ? null : ($call->getArgs()[0] ?? null);
		if ($arg === null || $arg->unpack) {
			return false;
		}

		$factory = $arg->value;
		if (
			$factory instanceof StaticCall
			&& !$factory->isPartialFunctionApplication()
			&& $factory->class instanceof Name
			&& $factory->class->toLowerString() === 'closure'
			&& $factory->name instanceof Identifier
			&& $factory->name->toLowerString() === 'fromcallable'
			&& isset($factory->getArgs()[0])
		) {
			$factory = $factory->getArgs()[0]->value;
		}

		if ($factory instanceof Array_ && count($factory->items) === 2) {
			[$object, $name] = $factory->items;

			return $name->value instanceof String_ && $this->methodGivesNoNull(
				$object->value,
				$name->value->value,
				$frame,
			);
		}

		if ($factory instanceof MethodCall) {
			return $factory->isFirstClassCallable()
				&& $factory->name instanceof Identifier
				&& $this->methodGivesNoNull($factory->var, $factory->name->toString(), $frame);
		}

		if (!$factory instanceof Closure && !$factory instanceof ArrowFunction) {
			return false;
		}

		return self::excludesNull($factory->returnType)
			|| ($factory instanceof ArrowFunction
				? $this->isNoNull($factory->expr, $factory, $frame)
				: $this->returnsNoNull($factory, $frame));
	}

	private static function excludesNull(?Node $type): bool
	{
		if ($type === null || $type instanceof NullableType) {
			return false;
		}

		if ($type instanceof UnionType) {
			foreach ($type->types as $member) {
				if (!self::excludesNull($member)) {
					return false;
				}
			}

			return true;
		}

		return !$type instanceof Identifier || !in_array(
			$type->toLowerString(),
			['null', 'mixed', 'void', 'never'],
			true,
		);
	}

	private function returnsNoNull(Closure $factory, Frame $frame): bool
	{
		$own = self::ownNodes($factory);
		if ($own === null || !self::ends($factory->stmts)) {
			return false;
		}

		foreach ($own as $node) {
			if ($node instanceof Return_ && ($node->expr === null || !$this->isNoNull($node->expr, $factory, $frame))) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The nodes of the body without those of the functions and classes in it.
	 *
	 * @return list<Node>|null null for a body whose order of statements is not that of the source or that is a generator
	 */
	private static function ownNodes(Closure $factory): ?array
	{
		$visitor = new class extends NodeVisitorAbstract {

			/** @var list<Node> */
			public array $nodes = [];

			public function enterNode(Node $node): ?int
			{
				if ($node instanceof FunctionLike || $node instanceof Stmt\ClassLike) {
					return NodeVisitor::DONT_TRAVERSE_CHILDREN;
				}

				$this->nodes[] = $node;

				return null;
			}

		};
		(new NodeTraverser($visitor))->traverse($factory->stmts);
		foreach ($visitor->nodes as $node) {
			if ($node instanceof Yield_ || $node instanceof YieldFrom || $node instanceof Goto_) {
				return null;
			}
		}

		return $visitor->nodes;
	}

	/**
	 * Whether the statements never run past their end.
	 *
	 * @param array<Stmt> $stmts
	 */
	private static function ends(array $stmts): bool
	{
		foreach ($stmts as $stmt) {
			if ($stmt instanceof Return_ || ($stmt instanceof Expression && $stmt->expr instanceof Throw_)) {
				return true;
			}

			if (
				!$stmt instanceof If_
				|| $stmt->else === null
				|| !self::ends($stmt->stmts)
				|| !self::ends($stmt->else->stmts)
			) {
				continue;
			}

			$ends = true;
			foreach ($stmt->elseifs as $elseif) {
				$ends = $ends && self::ends($elseif->stmts);
			}

			if ($ends) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param Closure|ArrowFunction $factory
	 * @param bool $locals whether a local is looked up, false for the value of one
	 */
	private function isNoNull(Expr $expr, $factory, Frame $frame, bool $locals = true): bool
	{
		if ($expr instanceof New_ || $expr instanceof Clone_ || $expr instanceof Throw_) {
			return true;
		}

		if ($expr instanceof Assign) {
			return $this->isNoNull($expr->expr, $factory, $frame, $locals);
		}

		if ($expr instanceof Ternary) {
			return $expr->if !== null
				&& $this->isNoNull($expr->if, $factory, $frame, $locals)
				&& $this->isNoNull($expr->else, $factory, $frame, $locals);
		}

		if ($expr instanceof Coalesce) {
			return $this->isNoNull($expr->right, $factory, $frame, $locals);
		}

		if ($expr instanceof MethodCall) {
			return !$expr->isPartialFunctionApplication()
				&& $expr->name instanceof Identifier
				&& !$factory->static
				&& $this->methodGivesNoNull($expr->var, $expr->name->toString(), $frame);
		}

		return $locals
			&& $expr instanceof Variable
			&& is_string($expr->name)
			&& $factory instanceof Closure
			&& $this->isCreatedLocal($expr, $expr->name, $factory, $frame);
	}

	/**
	 * Whether the body gives the local a value that is not null in a statement of its own before the read, and nothing
	 * else anywhere.
	 */
	private function isCreatedLocal(Variable $read, string $name, Closure $factory, Frame $frame): bool
	{
		$assigned = false;
		foreach ($factory->stmts as $stmt) {
			$assigned = $assigned || (
				$stmt->getEndFilePos() < $read->getStartFilePos()
				&& $stmt instanceof Expression
				&& $stmt->expr instanceof Assign
				&& $stmt->expr->var instanceof Variable
				&& $stmt->expr->var->name === $name
			);
		}

		if (!$assigned) {
			return false;
		}

		$effects = VariableEffects::of($factory);
		$lexical = $frame->isFree() ? null : $frame->getLexicalClass();
		$arguments = $effects->argumentEffects();
		foreach ($effects->effects() as $index => $effect) {
			if ($effect->getName() !== null && $effect->getName() !== $name) {
				continue;
			}

			$kind = $effect->getKind();
			$reason = $effect->getReason();
			$value = $effect->getValue();
			$argument = $arguments[$index] ?? null;
			if (
				$effect->getTier() === Tier::NEVER
				|| in_array($kind, self::KEEPING, true)
				|| (
					$kind === VariableEffect::EXPOSED
					&& ($reason->is(Reason::CLOSURE_USE, 'byValue') || $reason->is(Reason::ARROW_FUNCTION, 'byValue'))
				)
				|| (
					$kind === VariableEffect::WRITE
					&& $reason->is(Reason::ASSIGN)
					&& $value !== null
					&& $this->isNoNull($value, $factory, $frame, false)
				)
				|| (
					$kind === VariableEffect::MAY_WRITE
					&& $reason->is(Reason::BY_REFERENCE)
					&& $argument !== null
					&& !$this->passing->byReference(
						$argument[0],
						$argument[1],
						$effects,
						$lexical,
						fn (Expr $receiver): ?ClassReflection => $this->declared->classOf($receiver, $frame),
						function (string $file): void {
							$this->readFiles[$file] = true;
						},
					)
				)
			) {
				continue;
			}

			return false;
		}

		return true;
	}

	/**
	 * Whether the method, called on what `$this` of the factory's body is or holds, declares a return type without null.
	 */
	private function methodGivesNoNull(Expr $object, string $method, Frame $frame): bool
	{
		$root = $object;
		while ($root instanceof PropertyFetch || $root instanceof MethodCall) {
			$root = $root->var;
		}

		if (!$root instanceof Variable || $root->name !== 'this') {
			return false;
		}

		$class = $this->declared->classOf($object, $frame);
		if ($class === null || !$class->hasMethod($method)) {
			return false;
		}

		$declaring = $class->getMethod($method, new OutOfClassScope());
		$file = $declaring->getDeclaringClass()->getFileName();
		if ($file !== null) {
			$this->readFiles[$file] = true;
		}

		return $declaring->getVariants()[0]->getReturnType()->isNull()->no();
	}

}
