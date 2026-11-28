<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Model\EventSenders;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ReflectionProvider;
use Throwable;
use function array_key_exists;
use function array_unshift;
use function assert;
use function count;
use function implode;
use function in_array;
use function is_string;
use function lcfirst;
use function spl_object_id;
use function strlen;
use function strncmp;
use function strtolower;
use function substr;

// The object a handler's parameter is, as a path of literal names from `$this`: a method of the class appended only to
// events of `$this` or of a child read by literal names (`$this['grid']->onAnchor[] = [$this, 'anchored']`), every
// append on the same path, at a position the event passes its object at (EventSenders), the parameter never written in
// the method. The method is private or its class final, since a subclass's registrations are not read; a method named
// anywhere else in the class (a direct call, a callable handed elsewhere) has no path. The owner's ruling of 2026-11-28:
// a handler receives the object it was registered on, its public visibility is incidental.
final class HandlerSenders
{

	private ReflectionProvider $reflectionProvider;

	private Parser $parser;

	private ComponentChildren $children;

	private EventSenders $senders;

	/** @var array<string, string|null> */
	private array $paths = [];

	public function __construct(ReflectionProvider $reflectionProvider, Parser $parser, ComponentChildren $children)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->parser = $parser;
		$this->children = $children;
		$this->senders = new EventSenders($reflectionProvider, $parser);
	}

	public function pathOf(string $className, string $methodName, string $parameter): ?string
	{
		$key = strtolower($className) . "\0" . strtolower($methodName) . "\0" . $parameter;
		if (!array_key_exists($key, $this->paths)) {
			$this->paths[$key] = $this->compute($className, $methodName, $parameter);
		}

		return $this->paths[$key];
	}

	private function compute(string $className, string $methodName, string $parameter): ?string
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return null;
		}

		$native = $this->reflectionProvider->getClass($className)->getNativeReflection();
		if (!$native->hasMethod($methodName)) {
			return null;
		}

		$method = $native->getMethod($methodName);
		$file = $native->getFileName();
		if (
			$method->getDeclaringClass()->getName() !== $native->getName()
			|| $file === false
			|| (!$native->isFinal() && !$method->isPrivate())
		) {
			return null;
		}

		$position = null;
		foreach ($method->getParameters() as $index => $param) {
			if ($param->getName() === $parameter) {
				$position = $param->isPassedByReference() || $param->isVariadic() ? null : $index;
			}
		}

		$class = $this->classNode($file, $native->getName());
		if ($position === null || $class === null) {
			return null;
		}

		$body = null;
		foreach ($class->getMethods() as $node) {
			if ($node->name->toLowerString() === strtolower($methodName)) {
				$body = $node;
			}
		}

		if ($body === null || self::writes($body, $parameter)) {
			return null;
		}

		$path = null;
		$registrations = 0;
		$finder = new NodeFinder();
		$appended = [];
		$assigns = [];
		foreach ($class->getMethods() as $inMethod) {
			foreach ($finder->findInstanceOf($inMethod->stmts ?? [], Assign::class) as $assign) {
				$assigns[] = [$assign, $inMethod];
			}
		}

		foreach ($assigns as [$assign, $inMethod]) {
			if (
				!$assign->var instanceof ArrayDimFetch
				|| $assign->var->dim !== null
				|| !$assign->var->var instanceof PropertyFetch
				|| !$assign->var->var->name instanceof Identifier
				|| !self::names($assign->expr, $methodName)
			) {
				continue;
			}

			$appended[spl_object_id($assign->expr)] = true;
			$segments = self::pathFromThis($assign->var->var->var) ?? self::createdBy(
				$assign->var->var->var,
				$inMethod,
			);
			if ($segments === null) {
				return null;
			}

			$at = implode('-', $segments);
			if ($path !== null && $path !== $at) {
				return null;
			}

			$event = $assign->var->var->name->toString();
			$holders = $this->classesAt($native->getName(), $at);
			if ($holders === null) {
				return null;
			}

			foreach ($holders as $holder) {
				if (!in_array($position, $this->senders->positions($holder, $event), true)) {
					return null;
				}
			}

			$path = $at;
			$registrations++;
		}

		foreach ($finder->find($class->stmts, static fn (Node $node): bool => self::names($node, $methodName)
			|| ($node instanceof MethodCall
				&& $node->var instanceof Variable
				&& $node->var->name === 'this'
				&& $node->name instanceof Identifier
				&& $node->name->toLowerString() === strtolower($methodName))) as $naming) {
			if (!isset($appended[spl_object_id($naming)])) {
				return null;
			}
		}

		return $registrations === 0 ? null : $path;
	}

	/**
	 * @return list<string>|null
	 */
	private function classesAt(string $className, string $path): ?array
	{
		if ($path === '') {
			return [$className];
		}

		$answer = $this->children->childOf($className, $path);
		if ($answer === null || $answer->getClasses() === []) {
			return null;
		}

		return $answer->getClasses();
	}

	private static function names(Node $node, string $methodName): bool
	{
		if ($node instanceof Array_) {
			return count($node->items) === 2
				&& $node->items[0] !== null
				&& $node->items[1] !== null
				&& $node->items[0]->value instanceof Variable
				&& $node->items[0]->value->name === 'this'
				&& $node->items[1]->value instanceof String_
				&& strtolower($node->items[1]->value->value) === strtolower($methodName);
		}

		return $node instanceof MethodCall
			&& $node->isFirstClassCallable()
			&& $node->var instanceof Variable
			&& $node->var->name === 'this'
			&& $node->name instanceof Identifier
			&& $node->name->toLowerString() === strtolower($methodName);
	}

	/**
	 * @return list<string>|null
	 */
	private static function pathFromThis(Expr $receiver): ?array
	{
		$segments = [];
		while (true) {
			if ($receiver instanceof Variable && $receiver->name === 'this') {
				return $segments;
			}

			if ($receiver instanceof ArrayDimFetch && $receiver->dim instanceof String_) {
				$name = $receiver->dim->value;
				$receiver = $receiver->var;
			} elseif (
				$receiver instanceof MethodCall
				&& $receiver->name instanceof Identifier
				&& $receiver->name->toLowerString() === 'getcomponent'
				&& count($receiver->getArgs()) === 1
				&& $receiver->getArgs()[0]->value instanceof String_
			) {
				$name = $receiver->getArgs()[0]->value->value;
				$receiver = $receiver->var;
			} else {
				return null;
			}

			array_unshift($segments, $name);
		}
	}

	// A local a component factory assigns once and returns on every return is the component it creates.

	/**
	 * @return list<string>|null
	 */
	private static function createdBy(Expr $receiver, ClassMethod $method): ?array
	{
		$name = $method->name->toString();
		if (
			!$receiver instanceof Variable
			|| !is_string($receiver->name)
			|| strncmp(strtolower($name), 'createcomponent', 15) !== 0
			|| strlen($name) === 15
		) {
			return null;
		}

		$variable = $receiver->name;
		$finder = new NodeFinder();
		$writes = 0;
		foreach ($finder->find($method->stmts ?? [], static fn (Node $node): bool => $node instanceof Assign
			|| $node instanceof AssignRef
			|| $node instanceof AssignOp) as $write) {
			assert($write instanceof Assign || $write instanceof AssignRef || $write instanceof AssignOp);
			if ($write->var instanceof Variable) {
				$writes += $write->var->name === $variable ? ($write instanceof Assign ? 1 : 2) : 0;
			} elseif (
				($write->var instanceof Array_ || $write->var instanceof List_)
				&& $finder->findFirst([$write->var], static fn (Node $node): bool => $node instanceof Variable
					&& $node->name === $variable) !== null
			) {
				$writes += 2;
			}
		}

		if ($writes !== 1 || self::writes($method, $variable, true)) {
			return null;
		}

		$closures = [];
		foreach ($finder->find(
			$method->stmts ?? [],
			static fn (Node $node): bool => $node instanceof Closure || $node instanceof ArrowFunction,
		) as $closure) {
			$closures[] = [$closure->getStartFilePos(), $closure->getEndFilePos()];
		}

		$returns = 0;
		foreach ($finder->findInstanceOf($method->stmts ?? [], Return_::class) as $return) {
			foreach ($closures as [$start, $end]) {
				if ($start <= $return->getStartFilePos() && $return->getStartFilePos() <= $end) {
					continue 2;
				}
			}

			if (!$return->expr instanceof Variable || $return->expr->name !== $variable) {
				return null;
			}

			$returns++;
		}

		return $returns === 0 ? null : [lcfirst(substr($name, 15))];
	}

	private static function writes(ClassMethod $method, string $parameter, bool $exceptAssign = false): bool
	{
		$is = static fn (?Node $node): bool => $node instanceof Variable
			&& (!is_string($node->name) || $node->name === $parameter);

		return (new NodeFinder())->findFirst(
			$method->stmts ?? [],
			static function (Node $node) use ($is, $parameter, $exceptAssign): bool {
				if ($node instanceof Variable && !is_string($node->name)) {
					return true;
				}

				if (
					$node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp
				) {
					return !$exceptAssign && (new NodeFinder())->findFirst([$node->var], $is) !== null;
				}

				if ($node instanceof Foreach_) {
					return $is($node->valueVar) || $is($node->keyVar)
						|| (new NodeFinder())->findFirst([$node->valueVar], $is) !== null;
				}

				if ($node instanceof Unset_ || $node instanceof Global_ || $node instanceof Static_) {
					return (new NodeFinder())->findFirst(
						[$node],
						static fn (Node $inner): bool => $inner instanceof Variable
							&& $inner->name === $parameter,
					) !== null;
				}

				if ($node instanceof Closure) {
					foreach ($node->uses as $use) {
						if ($use->byRef && $use->var->name === $parameter) {
							return true;
						}
					}
				}

				if ($node instanceof FuncCall && $node->name instanceof Name) {
					if (in_array($node->name->toLowerString(), ['extract', 'parse_str'], true)) {
						return true;
					}
				}

				if ($node instanceof MethodCall || $node instanceof FuncCall) {
					foreach ($node->getArgs() as $arg) {
						if ($arg instanceof Arg && $is($arg->value) && $arg->byRef) {
							return true;
						}
					}
				}

				return false;
			},
		) !== null;
	}

	private function classNode(string $file, string $name): ?ClassLike
	{
		try {
			$stmts = $this->parser->parseFile($file);
		} catch (Throwable $e) {
			return null;
		}

		foreach ((new NodeFinder())->findInstanceOf($stmts, ClassLike::class) as $node) {
			if ($node->namespacedName !== null && strtolower($node->namespacedName->toString()) === strtolower($name)) {
				return $node;
			}
		}

		return null;
	}

}
