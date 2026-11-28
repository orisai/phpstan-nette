<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Dispatch;

use OriPhpstan\Nette\Tracing\Compose\ExpressionTypes;
use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Summary\BodyNodes;
use OriPhpstan\Nette\Tracing\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\Stmt\Unset_;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\Php\PhpPropertyReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\StaticType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_keys;
use function count;
use function in_array;
use function is_string;
use function spl_object_id;
use function strtolower;

// The class an expression is declared to hold, without a scope: `$this`, a `new`, a parameter by its declared type, a
// local the body assigns once and writes no other way, a property, a method or static call by its declared type
// (PHPDoc included, `static` the class it is called on). Null where one class is not declared. The classes whose
// declarations were read are recorded: an answer depends on their files.
final class DeclaredClasses
{

	public const MAX_DEPTH = 8;

	private ReflectionProvider $reflectionProvider;

	/** @var array<string, true> */
	private array $readFiles = [];

	/** @var array<string, Expr|false> */
	private array $assigned = [];

	/** @var array<int, array<string, true>> */
	private array $recordings = [];

	private DeclarationMemo $memo;

	private ?ExpressionTypes $types;

	private ?VendorBoundary $boundary;

	public function __construct(
		ReflectionProvider $reflectionProvider,
		?DeclarationMemo $memo = null,
		?ExpressionTypes $types = null,
		?VendorBoundary $boundary = null
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->memo = $memo ?? new DeclarationMemo();
		$this->types = $boundary === null ? null : $types;
		$this->boundary = $boundary;
	}

	public function classOf(Expr $expr, Frame $frame, int $depth = 0): ?ClassReflection
	{
		$key = 'class' . "\0" . self::frameKey($frame) . "\0" . spl_object_id($expr) . "\0" . $depth;

		return self::classIn(
			$this->remembered($key, $expr, fn (): ?ClassReflection => $this->resolved($expr, $frame, $depth)),
		);
	}

	/**
	 * @param callable(): ?string $compute
	 */
	public function rememberedName(string $key, Node $node, callable $compute): ?string
	{
		$name = $this->remembered($key, $node, $compute);

		return is_string($name) ? $name : null;
	}

	/**
	 * @param ClassReflection|string|null $value
	 */
	private static function classIn($value): ?ClassReflection
	{
		return $value === null || is_string($value) ? null : $value;
	}

	// What the compute reads is recorded with its answer and read again where the answer is taken from the memo.

	/**
	 * @param callable(): (ClassReflection|string|null) $compute
	 * @return ClassReflection|string|null
	 */
	private function remembered(string $key, ?Node $node, callable $compute)
	{
		$known = $this->memo->get($key, $node);
		if ($known !== null) {
			foreach ($known[1] as $file) {
				$this->readFile($file);
			}

			return $known[0];
		}

		$recording = count($this->recordings);
		$this->recordings[$recording] = [];
		try {
			$value = $compute();
			$files = array_keys($this->recordings[$recording]);
		} finally {
			unset($this->recordings[$recording]);
		}

		$this->memo->set($key, $node, $value, $files);

		return $value;
	}

	// What an answer depends on is the frame's class and body, not the path reaching it.
	public static function frameKey(Frame $frame): string
	{
		return $frame->isFree()
			? "\0" . spl_object_id($frame->getNode())
			: $frame->getEntryClass()->getName() . "\0" . $frame->getLexicalClass()->getName() . "\0"
				. spl_object_id($frame->getNode());
	}

	private function resolved(Expr $expr, Frame $frame, int $depth): ?ClassReflection
	{
		if ($expr instanceof Variable && $expr->name === 'this') {
			return $frame->isFree() ? null : $frame->getEntryClass();
		}

		if ($depth > self::MAX_DEPTH) {
			return null;
		}

		if ($expr instanceof New_) {
			return $expr->class instanceof Name ? $this->named($this->nameOf($expr->class, $frame)) : null;
		}

		if ($expr instanceof Variable && is_string($expr->name)) {
			return $this->variable($expr->name, $frame, $depth) ?? $this->typed($expr, $frame);
		}

		if (
			(
				$expr instanceof PropertyFetch
				|| $expr instanceof NullsafePropertyFetch
			)
			&& $expr->name instanceof Identifier
		) {
			$owner = $this->classOf($expr->var, $frame, $depth + 1);
			$name = $expr->name->toString();
			$private = $owner === null ? null : $this->ownPrivate($expr->var, $name, $frame);
			if ($owner !== null && $private !== null) {
				$this->read($private->getDeclaringClass());

				return $this->single($private->getReadableType(), $owner);
			}

			if ($owner === null || !$owner->hasInstanceProperty($name)) {
				return null;
			}

			$property = $owner->getInstanceProperty($name, new OutOfClassScope());
			$this->read($property->getDeclaringClass());

			return $this->single($property->getReadableType(), $owner);
		}

		if (($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall) && $expr->name instanceof Identifier) {
			return $this->returned($this->classOf($expr->var, $frame, $depth + 1), $expr->name->toString());
		}

		if ($expr instanceof StaticCall && $expr->class instanceof Name && $expr->name instanceof Identifier) {
			return $this->returned($this->nameOf($expr->class, $frame), $expr->name->toString());
		}

		return null;
	}

	/**
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		$files = [];
		foreach ($this->readFiles as $file => $_) {
			$files[] = $file;
		}

		return $files;
	}

	private function returned(?ClassReflection $owner, string $name): ?ClassReflection
	{
		if ($owner === null) {
			return null;
		}

		return self::classIn($this->remembered(
			'returned' . "\0" . $owner->getName() . "\0" . strtolower($name),
			null,
			fn (): ?ClassReflection => $this->returnedBy($owner, $name),
		));
	}

	private function returnedBy(ClassReflection $owner, string $name): ?ClassReflection
	{
		if (!$owner->hasMethod($name)) {
			return null;
		}

		$method = $owner->getMethod($name, new OutOfClassScope());
		$this->read($method->getDeclaringClass());

		return $this->single($method->getVariants()[0]->getReturnType(), $owner);
	}

	private function variable(string $name, Frame $frame, int $depth): ?ClassReflection
	{
		$node = $frame->getNode();
		$assigned = $this->assignedOnce($node, $name);
		if ($assigned === false) {
			return null;
		}

		if ($assigned !== null) {
			return $this->classOf($assigned, $frame, $depth + 1);
		}

		foreach ($node->params as $param) {
			if (!$param->var instanceof Variable || $param->var->name !== $name) {
				continue;
			}

			if ($param->variadic) {
				return null;
			}

			if ($node instanceof ClassMethod && !$frame->isFree()) {
				$lexical = $frame->getLexicalClass();
				if ($lexical->hasNativeMethod($node->name->toString())) {
					foreach ($lexical->getNativeMethod(
						$node->name->toString(),
					)->getVariants()[0]->getParameters() as $parameter) {
						if ($parameter->getName() === $name) {
							$this->read($lexical);

							return $this->single($parameter->getType(), $lexical);
						}
					}
				}
			}

			return $param->type instanceof Name ? $this->named($this->nameOf($param->type, $frame)) : null;
		}

		return null;
	}

	// The one expression a body assigns to a local of its own and writes no other way; null for none, false where it
	// may hold anything else.

	/**
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
	 * @return Expr|false|null
	 */
	private function assignedOnce($node, string $name)
	{
		$key = spl_object_id($node) . "\0" . $name;
		if (isset($this->assigned[$key])) {
			return $this->assigned[$key];
		}

		if ($node instanceof Closure) {
			foreach ($node->uses as $use) {
				if ($use->var->name === $name) {
					return $this->assigned[$key] = false;
				}
			}
		}

		$assignments = [];
		$other = false;
		$stmts = $node instanceof ArrowFunction ? [$node->expr] : ($node->getStmts() ?? []);
		foreach (BodyNodes::find($stmts, static fn (Node $inner): bool => true, true) as $inner) {
			if ($inner instanceof Assign && $inner->var instanceof Variable && $inner->var->name === $name) {
				$assignments[] = $inner->expr;
			} elseif (self::writes($inner, $name)) {
				$other = true;
			}
		}

		foreach ($node->params as $param) {
			if ($param->var instanceof Variable && $param->var->name === $name && $assignments !== []) {
				$other = true;
			}
		}

		if ($other || count($assignments) > 1 || self::capturesByReference($stmts, $name)) {
			return $this->assigned[$key] = false;
		}

		if ($assignments === []) {
			return null;
		}

		return $this->assigned[$key] = $assignments[0];
	}

	/**
	 * @param array<Node> $stmts
	 */
	private static function capturesByReference(array $stmts, string $name): bool
	{
		foreach (BodyNodes::find($stmts, static fn (Node $inner): bool => $inner instanceof Closure) as $closure) {
			if (!$closure instanceof Closure) {
				continue;
			}

			foreach ($closure->uses as $use) {
				if ($use->byRef && $use->var->name === $name) {
					return true;
				}
			}
		}

		return false;
	}

	private static function writes(Node $inner, string $name): bool
	{
		if ($inner instanceof Variable) {
			return !is_string($inner->name);
		}

		if ($inner instanceof AssignRef || $inner instanceof AssignOp) {
			return self::names($inner->var, $name);
		}

		if ($inner instanceof Assign) {
			return $inner->var instanceof List_ && self::names($inner->var, $name);
		}

		if ($inner instanceof Foreach_) {
			return self::names($inner->valueVar, $name) || ($inner->keyVar !== null && self::names(
				$inner->keyVar,
				$name,
			));
		}

		if ($inner instanceof Unset_) {
			foreach ($inner->vars as $var) {
				if (self::names($var, $name)) {
					return true;
				}
			}

			return false;
		}

		return $inner instanceof Static_ || $inner instanceof Global_
			|| ($inner instanceof FuncCall && $inner->name instanceof Name
				&& in_array(
					strtolower($inner->name->toString()),
					['extract', 'parse_str', 'compact', 'get_defined_vars'],
					true,
				));
	}

	private static function names(Expr $target, string $name): bool
	{
		if ($target instanceof Variable) {
			return $target->name === $name;
		}

		if ($target instanceof List_ || $target instanceof Array_) {
			foreach ($target->items as $item) {
				if ($item !== null && self::names($item->value, $name)) {
					return true;
				}
			}
		}

		return false;
	}

	// `$this->x` in a body of a class declaring a private `x` is that property, whichever subclass runs the body.
	private function ownPrivate(Expr $var, string $name, Frame $frame): ?PhpPropertyReflection
	{
		if (!$var instanceof Variable || $var->name !== 'this' || $frame->isFree()) {
			return null;
		}

		$lexical = $frame->getLexicalClass();
		if (!$lexical->hasNativeProperty($name)) {
			return null;
		}

		$property = $lexical->getNativeProperty($name);

		return $property->isPrivate() && !$property->isStatic() ? $property : null;
	}

	// A local of a script or function whose body declares no class for it (one an included file defines, a `@var` of the
	// assignment, a generic factory's result) is the class PHPStan's scope gives it at the read.
	private function typed(Variable $expr, Frame $frame): ?ClassReflection
	{
		if (
			$this->types === null
			|| $this->boundary === null
			|| !$frame->isFree()
			|| !$this->boundary->isFirstParty($frame->getStandingFile())
		) {
			return null;
		}

		$read = [];
		$type = TypeCombinator::removeNull($this->types->typeOf($expr, $frame, $read));
		foreach ($read as $file) {
			$this->readFile($file);
		}

		$classes = $type->getObjectClassReflections();

		return count($classes) === 1 ? $this->named($classes[0]) : null;
	}

	private function nameOf(Name $name, Frame $frame): ?ClassReflection
	{
		$lower = strtolower($name->toString());
		if ($lower === 'self') {
			return $frame->isFree() ? null : $frame->getLexicalClass();
		}

		if ($lower === 'static') {
			return $frame->isFree() ? null : $frame->getEntryClass();
		}

		if ($lower === 'parent') {
			return $frame->isFree() ? null : $frame->getLexicalClass()->getParentClass();
		}

		return $this->reflectionProvider->hasClass($name->toString())
			? $this->reflectionProvider->getClass($name->toString())
			: null;
	}

	private function single(Type $type, ClassReflection $owner): ?ClassReflection
	{
		$type = TypeCombinator::removeNull($type);
		if ($type instanceof StaticType) {
			return $owner;
		}

		$classes = $type->getObjectClassReflections();

		return count($classes) === 1 ? $this->named($classes[0]) : null;
	}

	private function named(?ClassReflection $class): ?ClassReflection
	{
		if ($class === null) {
			return null;
		}

		$this->read($class);
		foreach ($class->getAncestors() as $ancestor) {
			$this->read($ancestor);
		}

		return $class;
	}

	private function read(ClassReflection $class): void
	{
		$file = $class->getFileName();
		if ($file !== null) {
			$this->readFile($file);
		}
	}

	private function readFile(string $file): void
	{
		$this->readFiles[$file] = true;
		foreach ($this->recordings as $index => $_) {
			$this->recordings[$index][$file] = true;
		}
	}

}
