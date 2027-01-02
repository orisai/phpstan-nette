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
use PhpParser\Node\Expr\ConstFetch;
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
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_fill_keys;
use function array_key_exists;
use function array_keys;
use function count;
use function in_array;
use function is_string;

/**
 * What the factories of the multipliers a trace creates give for a name, by what they declare or return.
 */
final class MultiplierFactories
{

	/** The factory gives a component for every name. */
	public const ALWAYS = 'always';

	/** The factory declares or returns null. */
	public const NULLABLE = 'nullable';

	/** Nothing known of the factory says whether it gives null. */
	public const UNKNOWN = 'unknown';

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

	/** @var array<string, self::ALWAYS|self::NULLABLE|self::UNKNOWN> */
	private array $given = [];

	/** @var array<string, array<string, true>|null> null where a factory of the multiplier declares no class */
	private array $classes = [];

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

		$factory = self::factoryOf($call);
		$given = $factory === null ? self::UNKNOWN : $this->givenBy($factory, $frame);
		$known = $this->given[$id] ?? $given;
		$this->given[$id] = $known === self::NULLABLE || $given === self::NULLABLE
			? self::NULLABLE
			: ($known === $given ? $given : self::UNKNOWN);

		$classes = $factory === null ? [] : $this->declaredBy($factory, $frame);
		$joined = array_key_exists($id, $this->classes) ? $this->classes[$id] : [];
		$this->classes[$id] = $classes === [] || $joined === null ? null : $joined + array_fill_keys($classes, true);
	}

	/**
	 * @param array<string, true> $ids
	 * @return bool|null null where one of the objects is no multiplier the trace created
	 */
	public function createEveryChild(array $ids): ?bool
	{
		$creates = true;
		foreach ($ids as $id => $_) {
			if (!isset($this->given[$id])) {
				return null;
			}

			$creates = $creates && $this->given[$id] === self::ALWAYS;
		}

		return $ids === [] ? null : $creates;
	}

	/**
	 * @return self::ALWAYS|self::NULLABLE|self::UNKNOWN
	 */
	public function givenIn(string $id): string
	{
		return $this->given[$id] ?? self::UNKNOWN;
	}

	/**
	 * The classes the factory of the multiplier declares it returns.
	 *
	 * @return list<string> empty where it declares none
	 */
	public function classesIn(string $id): array
	{
		return array_keys($this->classes[$id] ?? []);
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

	private static function factoryOf(New_ $call): ?Expr
	{
		$arg = $call->isPartialFunctionApplication() ? null : ($call->getArgs()[0] ?? null);
		if ($arg === null || $arg->unpack) {
			return null;
		}

		$factory = $arg->value;

		return $factory instanceof StaticCall
			&& !$factory->isPartialFunctionApplication()
			&& $factory->class instanceof Name
			&& $factory->class->toLowerString() === 'closure'
			&& $factory->name instanceof Identifier
			&& $factory->name->toLowerString() === 'fromcallable'
			&& isset($factory->getArgs()[0])
				? $factory->getArgs()[0]->value
				: $factory;
	}

	/**
	 * @return self::ALWAYS|self::NULLABLE|self::UNKNOWN
	 */
	private function givenBy(Expr $factory, Frame $frame): string
	{
		$method = self::methodOf($factory);
		if ($method !== null) {
			return self::nullIn($this->returnTypeOf($method[0], $method[1], $frame));
		}

		if (!$factory instanceof Closure && !$factory instanceof ArrowFunction) {
			return self::UNKNOWN;
		}

		if (self::excludesNull($factory->returnType)) {
			return self::ALWAYS;
		}

		if (self::includesNull($factory->returnType)) {
			return self::NULLABLE;
		}

		if ($factory instanceof ArrowFunction) {
			return $this->isNoNull($factory->expr, $factory, $frame)
				? self::ALWAYS
				: ($this->mayBeNull($factory->expr, $factory, $frame) ? self::NULLABLE : self::UNKNOWN);
		}

		return $this->returnsNoNull($factory, $frame)
			? self::ALWAYS
			: ($this->mayReturnNull($factory, $frame) ? self::NULLABLE : self::UNKNOWN);
	}

	/**
	 * @return list<string>
	 */
	private function declaredBy(Expr $factory, Frame $frame): array
	{
		$method = self::methodOf($factory);
		if ($method === null && $factory instanceof ArrowFunction && $factory->returnType === null) {
			$method = $factory->static ? null : self::calledIn($factory->expr);
		}

		if ($method !== null) {
			$type = $this->returnTypeOf($method[0], $method[1], $frame);

			return $type === null ? [] : TypeCombinator::removeNull($type)->getObjectClassNames();
		}

		if (!$factory instanceof Closure && !$factory instanceof ArrowFunction) {
			return [];
		}

		$type = $factory->returnType instanceof NullableType ? $factory->returnType->type : $factory->returnType;

		return $type instanceof Name && !$type->isSpecialClassName() ? [$type->toString()] : [];
	}

	/**
	 * @return array{Expr, string}|null the object and the name of the method the callable is
	 */
	private static function methodOf(Expr $factory): ?array
	{
		if ($factory instanceof Array_ && count($factory->items) === 2) {
			[$object, $name] = $factory->items;

			return $name->value instanceof String_ ? [$object->value, $name->value->value] : null;
		}

		return $factory instanceof MethodCall
			&& $factory->isPartialFunctionApplication()
			&& $factory->name instanceof Identifier
				? [$factory->var, $factory->name->toString()]
				: null;
	}

	/**
	 * @return array{Expr, string}|null the object and the name of the method the expression calls
	 */
	private static function calledIn(Expr $expr): ?array
	{
		return $expr instanceof MethodCall
			&& !$expr->isPartialFunctionApplication()
			&& $expr->name instanceof Identifier
				? [$expr->var, $expr->name->toString()]
				: null;
	}

	/**
	 * @return self::ALWAYS|self::NULLABLE|self::UNKNOWN
	 */
	private static function nullIn(?Type $type): string
	{
		if ($type === null || $type instanceof MixedType) {
			return self::UNKNOWN;
		}

		return $type->isNull()->no() ? self::ALWAYS : self::NULLABLE;
	}

	private static function includesNull(?Node $type): bool
	{
		if ($type instanceof UnionType) {
			foreach ($type->types as $member) {
				if (self::includesNull($member)) {
					return true;
				}
			}
		}

		return $type instanceof NullableType
			|| ($type instanceof Identifier && $type->toLowerString() === 'null');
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
	 * Whether the body returns null in a statement of its own or ends in one that runs past its end.
	 */
	private function mayReturnNull(Closure $factory, Frame $frame): bool
	{
		$own = self::ownNodes($factory);
		if ($own === null) {
			return false;
		}

		foreach ($own as $node) {
			if (
				$node instanceof Return_
				&& ($node->expr === null || $this->mayBeNull($node->expr, $factory, $frame))
			) {
				return true;
			}
		}

		$last = $factory->stmts === [] ? null : $factory->stmts[count($factory->stmts) - 1];

		return $last === null
			|| ($last instanceof If_ && $last->else === null)
			|| ($last instanceof Expression && $last->expr instanceof Assign);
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
			$called = $factory->static ? null : self::calledIn($expr);

			return $called !== null
				&& self::nullIn($this->returnTypeOf($called[0], $called[1], $frame)) === self::ALWAYS;
		}

		return $locals
			&& $expr instanceof Variable
			&& is_string($expr->name)
			&& $factory instanceof Closure
			&& $this->isCreatedLocal($expr, $expr->name, $factory, $frame);
	}

	/**
	 * @param Closure|ArrowFunction $factory
	 */
	private function mayBeNull(Expr $expr, $factory, Frame $frame): bool
	{
		if ($expr instanceof ConstFetch) {
			return $expr->name->toLowerString() === 'null';
		}

		if ($expr instanceof Ternary) {
			return ($expr->if !== null && $this->mayBeNull($expr->if, $factory, $frame))
				|| $this->mayBeNull($expr->else, $factory, $frame);
		}

		if ($expr instanceof Coalesce) {
			return $this->mayBeNull($expr->right, $factory, $frame);
		}

		$called = $factory->static ? null : self::calledIn($expr);

		return $called !== null
			&& self::nullIn($this->returnTypeOf($called[0], $called[1], $frame)) === self::NULLABLE;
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
	 * The type a method called on what `$this` of the factory's body is or holds declares it returns.
	 */
	private function returnTypeOf(Expr $object, string $method, Frame $frame): ?Type
	{
		$root = $object;
		while ($root instanceof PropertyFetch || $root instanceof MethodCall) {
			$root = $root->var;
		}

		if (!$root instanceof Variable || $root->name !== 'this') {
			return null;
		}

		$class = $this->declared->classOf($object, $frame);
		if ($class === null || !$class->hasMethod($method)) {
			return null;
		}

		$declaring = $class->getMethod($method, new OutOfClassScope());
		$file = $declaring->getDeclaringClass()->getFileName();
		if ($file !== null) {
			$this->readFiles[$file] = true;
		}

		return $declaring->getVariants()[0]->getReturnType();
	}

}
