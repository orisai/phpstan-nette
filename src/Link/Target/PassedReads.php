<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Target;

use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Property;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_values;
use function count;
use function end;
use function in_array;
use function is_string;
use function stripos;
use function strncmp;
use function strtolower;

/**
 * The request parameters the callees an object is passed to read of it, through the parameter receiving it, a local or
 * a private property holding it, followed into the calls it is passed on to.
 */
final class PassedReads
{

	private const DEPTH = 16;

	private Parser $parser;

	private ReflectionProvider $reflectionProvider;

	/** @var list<string> */
	private array $names = [];

	private bool $open = false;

	private bool $action = false;

	/** @var list<string> */
	private array $files = [];

	/** @var array<string, true> */
	private array $seen = [];

	public function __construct(Parser $parser, ReflectionProvider $reflectionProvider)
	{
		$this->parser = $parser;
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * What the callees the class passes `$this` to read of it.
	 *
	 * @return array{list<string>, bool, bool, list<string>} the names read; whether a read cannot be told or a callee
	 *     is not known; whether a read names the action; the files the answer rests on
	 */
	public function of(ClassReflection $class, ClassLike $declaration): array
	{
		$this->names = [];
		$this->open = false;
		$this->action = false;
		$this->files = [];
		$this->seen = [];
		foreach ($declaration->getMethods() as $method) {
			$this->scan($method, [], [], $class, $declaration, 0, true);
		}

		return [$this->names, $this->open, $this->action, $this->files];
	}

	/**
	 * @param array<string, true> $locals the variables holding the object
	 * @param array<string, true> $properties the properties of `$this` holding it
	 * @param bool $origin whether `$this` is the object, which is then only followed into the calls it is passed to
	 */
	private function scan(
		FunctionLike $function,
		array $locals,
		array $properties,
		?ClassReflection $class,
		?ClassLike $classNode,
		int $depth,
		bool $origin = false
	): void
	{
		$statements = $function->getStmts();
		if ($statements === null) {
			return;
		}

		if (!$origin) {
			$locals = self::withAliases($statements, $locals, $properties);
		}

		$holders = new HolderVisitor($locals, $properties, $origin);
		$traverser = new NodeTraverser();
		$traverser->addVisitor($holders);
		$traverser->traverse($statements);
		foreach ($holders->getUses() as [$holder, $ancestors]) {
			$this->use($holder, $ancestors, $function, $class, $classNode, $depth, $origin);
		}
	}

	/**
	 * @param array<Node> $statements
	 * @param array<string, true> $locals
	 * @param array<string, true> $properties
	 * @return array<string, true>
	 */
	private static function withAliases(array $statements, array $locals, array $properties): array
	{
		$assigns = (new NodeFinder())->findInstanceOf($statements, Assign::class);
		do {
			$count = count($locals);
			foreach ($assigns as $assign) {
				if (
					$assign->var instanceof Variable
					&& is_string($assign->var->name)
					&& HolderVisitor::isHolder($assign->expr, $locals, $properties, false)
				) {
					$locals[$assign->var->name] = true;
				}
			}
		} while (count($locals) !== $count);

		return $locals;
	}

	/**
	 * @param list<Node> $ancestors the parent of the holder first
	 */
	private function use(
		Expr $holder,
		array $ancestors,
		FunctionLike $function,
		?ClassReflection $class,
		?ClassLike $classNode,
		int $depth,
		bool $origin
	): void
	{
		[$parent, $grandparent, $greatGrandparent] = $ancestors + [null, null, null];
		if ($parent instanceof Arg && $parent->value === $holder) {
			if ($grandparent instanceof CallLike) {
				$this->follow($grandparent, $parent, $function, $class, $depth);
			}

			return;
		}

		if ($origin) {
			return;
		}

		if (($parent instanceof MethodCall || $parent instanceof NullsafeMethodCall) && $parent->var === $holder) {
			if (!self::named($parent, 'getrequest')) {
				$this->read($parent, $grandparent);
			} elseif (
				($grandparent instanceof MethodCall || $grandparent instanceof NullsafeMethodCall)
				&& $grandparent->var === $parent
			) {
				$this->read($grandparent, $greatGrandparent);
			} elseif (!$grandparent instanceof Expression) {
				$this->open = true;
			}

			return;
		}

		if ($parent instanceof Assign && $parent->expr === $holder) {
			if ($parent->var instanceof Variable) {
				return;
			}

			$property = HolderVisitor::thisProperty($parent->var);
			if ($property !== null && $class !== null && $classNode !== null) {
				$this->property($property, $class, $classNode, $depth);

				return;
			}

			$this->open = true;

			return;
		}

		if (
			(($parent instanceof PropertyFetch || $parent instanceof NullsafePropertyFetch) && $parent->var === $holder)
			|| ($parent instanceof Assign && $parent->var === $holder)
			|| $parent instanceof Instanceof_
			|| $parent instanceof Identical
			|| $parent instanceof NotIdentical
			|| $parent instanceof Equal
			|| $parent instanceof NotEqual
			|| $parent instanceof Isset_
			|| $parent instanceof Empty_
			|| $parent instanceof BooleanNot
			|| $parent instanceof Param
			|| $parent instanceof ClosureUse
			|| $parent instanceof Expression
		) {
			return;
		}

		$this->open = true;
	}

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private function read(Expr $call, ?Node $parent): void
	{
		if (!$call->name instanceof Identifier) {
			$this->open = true;

			return;
		}

		if (self::named($call, 'getparameter')) {
			$key = $call->getArgs()[0]->value ?? null;
		} elseif (self::named($call, 'getparameters')) {
			$key = $parent instanceof ArrayDimFetch && $parent->var === $call ? $parent->dim : null;
		} else {
			return;
		}

		if (self::namesAction($key)) {
			$this->action = true;
		}

		if ($key instanceof String_) {
			$this->names[] = $key->value;
		} else {
			$this->open = true;
		}
	}

	private function property(string $name, ClassReflection $class, ClassLike $classNode, int $depth): void
	{
		$key = 'property:' . strtolower($class->getName()) . '::' . $name;
		if (isset($this->seen[$key])) {
			return;
		}

		$this->seen[$key] = true;
		if (!self::isPrivateProperty($classNode, $name)) {
			$this->open = true;

			return;
		}

		foreach ($classNode->getMethods() as $method) {
			$this->scan($method, [], [$name => true], $class, $classNode, $depth + 1);
		}
	}

	private static function isPrivateProperty(ClassLike $classNode, string $name): bool
	{
		foreach ($classNode->stmts as $statement) {
			if ($statement instanceof Property) {
				foreach ($statement->props as $property) {
					if ($property->name->toString() === $name) {
						return $statement->isPrivate();
					}
				}
			}
		}

		$constructor = $classNode->getMethod('__construct');
		foreach ($constructor === null ? [] : $constructor->getParams() as $parameter) {
			if ($parameter->var instanceof Variable && $parameter->var->name === $name && $parameter->flags !== 0) {
				return $parameter->isPrivate();
			}
		}

		return false;
	}

	private function follow(
		CallLike $call,
		Arg $argument,
		FunctionLike $function,
		?ClassReflection $class,
		int $depth
	): void
	{
		if ($argument->unpack || $depth >= self::DEPTH) {
			$this->open = true;

			return;
		}

		$callees = $this->callees($call, $function, $class);
		if ($callees === null) {
			$this->open = true;

			return;
		}

		$position = 0;
		foreach (array_values($call->getArgs()) as $index => $candidate) {
			if ($candidate === $argument) {
				$position = $index;
			}
		}

		foreach ($callees as [$callee, $calleeClass, $calleeNode]) {
			$parameter = self::parameter($callee, $argument, $position);
			if (
				$parameter === null
				|| $parameter->variadic
				|| !$parameter->var instanceof Variable
				|| !is_string($parameter->var->name)
			) {
				$this->open = true;

				continue;
			}

			$name = $parameter->var->name;
			$key = 'parameter:' . ($calleeClass === null ? '' : strtolower($calleeClass->getName())) . '::'
				. $callee->getStartLine() . '#' . $name;
			if (isset($this->seen[$key])) {
				continue;
			}

			$this->seen[$key] = true;
			$this->scan($callee, [$name => true], [], $calleeClass, $calleeNode, $depth + 1);
			if ($parameter->flags !== 0 && $calleeClass !== null && $calleeNode !== null) {
				$this->property($name, $calleeClass, $calleeNode, $depth);
			}
		}
	}

	private static function parameter(FunctionLike $callee, Arg $argument, int $position): ?Param
	{
		$parameters = $callee->getParams();
		if ($argument->name !== null) {
			foreach ($parameters as $parameter) {
				if ($parameter->var instanceof Variable && $parameter->var->name === $argument->name->toString()) {
					return $parameter;
				}
			}

			return null;
		}

		if (isset($parameters[$position])) {
			return $parameters[$position];
		}

		$last = end($parameters);

		return $last !== false && $last->variadic ? $last : null;
	}

	/**
	 * The bodies a call may run, each with the class `$this` is in it and the declaration it is in; an empty list where
	 * the callee reads no request (Nette's or PHP's own code taking no callback), null where it is not known.
	 *
	 * @return list<array{FunctionLike, ClassReflection|null, ClassLike|null}>|null
	 */
	private function callees(CallLike $call, FunctionLike $function, ?ClassReflection $class): ?array
	{
		if ($call instanceof FuncCall) {
			return $this->functionCallee($call);
		}

		if ($call instanceof New_) {
			$classes = $call->class instanceof Name ? $this->classesNamed($call->class, $class) : null;
			$method = '__construct';
		} elseif ($call instanceof StaticCall) {
			$classes = $call->class instanceof Name ? $this->classesNamed($call->class, $class) : null;
			$method = $call->name instanceof Identifier ? $call->name->toString() : null;
		} elseif ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) {
			$classes = $this->receiverClasses($call->var, $function, $class);
			$method = $call->name instanceof Identifier ? $call->name->toString() : null;
		} else {
			return null; // @codeCoverageIgnore the calls of PHP are function, method, static and constructor calls
		}

		if ($classes === null || $method === null) {
			return null;
		}

		$callees = [];
		foreach ($classes as $calleeClass) {
			$found = $this->method($calleeClass, $method);
			if ($found === null) {
				return null;
			}

			if ($found !== []) {
				$callees[] = $found;
			}
		}

		return $callees;
	}

	/**
	 * @return list<array{FunctionLike, ClassReflection|null, ClassLike|null}>|null
	 */
	private function functionCallee(FuncCall $call): ?array
	{
		if (!$call->name instanceof Name) {
			return null;
		}

		$namespaced = $call->name->getAttribute('namespacedName');
		$name = null;
		foreach ([$namespaced, $call->name] as $candidate) {
			if ($candidate instanceof Name && $this->reflectionProvider->hasFunction($candidate, null)) {
				$name = $candidate;

				break;
			}
		}

		if ($name === null) {
			return null;
		}

		$reflection = $this->reflectionProvider->getFunction($name, null);
		$file = $reflection->getFileName();
		if ($reflection->isBuiltin() || $file === null) {
			foreach ($reflection->getVariants() as $variant) {
				foreach ($variant->getParameters() as $parameter) {
					if (self::takesCallback($parameter->getName(), $parameter->getType())) {
						return null;
					}
				}
			}

			return [];
		}

		$this->files[] = $file;
		$declaration = (new NodeFinder())->findFirst(
			$this->parser->parseFile($file),
			static fn (Node $node): bool => $node instanceof Function_
				&& strtolower(DeclaredNames::ofFunction($node)) === strtolower($reflection->getName()),
		);

		return $declaration instanceof Function_ ? [[$declaration, null, null]] : null;
	}

	/**
	 * @return list<ClassReflection>|null
	 */
	private function classesNamed(Name $name, ?ClassReflection $class): ?array
	{
		$lower = $name->toLowerString();
		if (in_array($lower, ['self', 'static'], true)) {
			return $class === null ? null : [$class];
		}

		if ($lower === 'parent') {
			$parent = $class === null ? null : $class->getParentClass();

			return $parent === null ? null : [$parent];
		}

		return $this->reflectionProvider->hasClass($name->toString())
			? [$this->reflectionProvider->getClass($name->toString())]
			: null;
	}

	/**
	 * The classes a receiver is declared as: `$this`, `$this->p`, `$this->m()` and a parameter of the function, by
	 * their native types.
	 *
	 * @return list<ClassReflection>|null
	 */
	private function receiverClasses(Expr $receiver, FunctionLike $function, ?ClassReflection $class): ?array
	{
		if ($receiver instanceof Variable && $receiver->name === 'this') {
			return $class === null ? null : [$class];
		}

		if ($receiver instanceof Variable && is_string($receiver->name)) {
			foreach ($function->getParams() as $parameter) {
				if (
					$parameter->var instanceof Variable
					&& $parameter->var->name === $receiver->name
					&& $parameter->type instanceof Name
				) {
					return $this->classesNamed($parameter->type, $class);
				}
			}

			return null;
		}

		if (
			$class === null
			|| !($receiver instanceof PropertyFetch || $receiver instanceof MethodCall)
			|| !$receiver->var instanceof Variable
			|| $receiver->var->name !== 'this'
			|| !$receiver->name instanceof Identifier
		) {
			return null;
		}

		$name = $receiver->name->toString();
		if ($receiver instanceof PropertyFetch) {
			if (!$class->hasNativeProperty($name)) {
				return null;
			}

			$type = $class->getNativeProperty($name)->getNativeType();
		} else {
			if (!$class->hasNativeMethod($name)) {
				return null;
			}

			$types = [];
			foreach ($class->getNativeMethod($name)->getVariants() as $variant) {
				$types[] = $variant->getNativeReturnType();
			}

			$type = TypeCombinator::union(...$types);
		}

		$type = TypeCombinator::removeNull($type);
		$classes = $type->getObjectClassReflections();

		return $classes === [] || !$type->isObject()->yes() ? null : $classes;
	}

	/**
	 * The body of a method of a class: its own, a trait's or a parent's.
	 *
	 * @return array{FunctionLike, ClassReflection, ClassLike|null}|array{}|null an empty array where it reads no request
	 *     (none declared for a constructor, Nette's or PHP's own method taking no callback), null where it is not known
	 */
	private function method(ClassReflection $class, string $name): ?array
	{
		if ($class->isInterface()) {
			return null;
		}

		foreach ([$class, ...$class->getParents()] as $owner) {
			if (strncmp($owner->getName(), 'Nette\\', 6) === 0 || $owner->isInternal()) {
				return $this->ownMethod($owner, $name);
			}

			$found = $this->declared($owner, $name);
			if ($found !== null) {
				[$method, $node] = $found;

				return $method->stmts === null ? null : [$method, $class, $node];
			}
		}

		return strtolower($name) === '__construct' ? [] : null;
	}

	/**
	 * A method of Nette or of PHP: no read of a request, unless it takes a callback the object may be passed to.
	 *
	 * @return array{}|null
	 */
	private function ownMethod(ClassReflection $class, string $name): ?array
	{
		if (!$class->hasNativeMethod($name)) {
			return strtolower($name) === '__construct' ? [] : null;
		}

		foreach ($class->getNativeMethod($name)->getVariants() as $variant) {
			foreach ($variant->getParameters() as $parameter) {
				if (self::takesCallback($parameter->getName(), $parameter->getType())) {
					return null;
				}
			}
		}

		return [];
	}

	/**
	 * @return array{ClassMethod, ClassLike}|null
	 */
	private function declared(ClassReflection $class, string $name): ?array
	{
		$file = $class->getFileName();
		if ($file === null) {
			return null; // @codeCoverageIgnore a class outside PHP has a file
		}

		$this->files[] = $file;
		$key = strtolower($class->getName());
		$declaration = (new NodeFinder())->findFirst(
			$this->parser->parseFile($file),
			static fn (Node $node): bool => $node instanceof ClassLike && strtolower(
				DeclaredNames::ofClass($node) ?? '',
			) === $key,
		);
		if (!$declaration instanceof ClassLike) {
			return null; // @codeCoverageIgnore the file PHPStan reflects a class from declares it
		}

		$method = $declaration->getMethod($name);
		if ($method !== null) {
			return [$method, $declaration];
		}

		foreach ($class->getTraits() as $trait) {
			$found = $this->declared($trait, $name);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}

	private static function takesCallback(string $name, Type $type): bool
	{
		return stripos($name, 'callback') !== false || $type->isCallable()->yes();
	}

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private static function named(Expr $call, string $name): bool
	{
		return $call->name instanceof Identifier && $call->name->toLowerString() === $name;
	}

	private static function namesAction(?Node $key): bool
	{
		return ($key instanceof String_ && $key->value === 'action')
			|| (
				$key instanceof ClassConstFetch
				&& $key->name instanceof Identifier
				&& in_array($key->name->toString(), ['ActionKey', 'ACTION_KEY'], true)
			);
	}

}
