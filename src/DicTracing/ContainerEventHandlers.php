<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\DicTracing;

use Nette\DI\Container;
use OriPhpstan\Nette\Dic\Metadata\MultiContainerRegistry;
use OriPhpstan\Nette\NetteTracing\AppendedHandlers;
use OriPhpstan\Nette\NetteTracing\EventHandlerSource;
use OriPhpstan\Nette\Tracing\Compose\Frame;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use function count;
use function file_get_contents;
use function in_array;
use function is_string;
use function ltrim;
use function strtolower;

// Handlers the DI container appends to an event of a service of the class: a setup such as
// `- '$onStartup[]' = [@handler, started]` compiles into the service's factory method of the compiled container as
// `$service->onStartup[] = [$this->getService('handler'), 'started']`. A handler naming a service, a type or a class
// runs as a method of an object of that class; one the compiled code does not name that way (a closure, an expression)
// is not run.
final class ContainerEventHandlers implements EventHandlerSource
{

	private MultiContainerRegistry $registry;

	private ReflectionProvider $reflectionProvider;

	/** @var array<string, list<ClassMethod>> */
	private array $methods = [];

	public function __construct(MultiContainerRegistry $registry, ReflectionProvider $reflectionProvider)
	{
		$this->registry = $registry;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function appendedHandlers(ClassReflection $class, string $event): AppendedHandlers
	{
		if (!$this->registry->isActive()) {
			return new AppendedHandlers();
		}

		$handlers = [];
		$files = [];
		foreach ($this->registry->getServicesOfClass($class->getName()) as [$profile, $service, $file]) {
			$factory = $this->factory($file, Container::getMethodName($service));
			if ($factory === null) {
				continue;
			}

			if (!in_array($file, $files, true)) {
				$files[] = $file;
			}

			$frame = new Frame(
				$class,
				$class,
				$factory->name->toString(),
				$file,
				$file . ':' . $factory->name->toString(),
				$factory,
			);
			foreach ((new NodeFinder())->findInstanceOf($factory->stmts ?? [], Assign::class) as $assign) {
				if (!self::appendsTo($assign, $event)) {
					continue;
				}

				$handler = $this->handler($assign->expr, $profile);
				if ($handler !== null) {
					$handlers[] = [$handler, $frame];
				}
			}
		}

		return new AppendedHandlers($handlers, $files);
	}

	private static function appendsTo(Assign $assign, string $event): bool
	{
		return $assign->var instanceof ArrayDimFetch
			&& $assign->var->dim === null
			&& $assign->var->var instanceof PropertyFetch
			&& $assign->var->var->var instanceof Variable
			&& $assign->var->var->var->name === 'service'
			&& $assign->var->var->name instanceof Identifier
			&& $assign->var->var->name->toString() === $event;
	}

	// `[receiver, 'method']` naming the receiver's class: a service, a type, a class, an instance created there.
	private function handler(Expr $handler, string $profile): ?Expr
	{
		if (
			!$handler instanceof Array_
			|| count($handler->items) !== 2
			|| !$handler->items[1]->value instanceof String_
		) {
			return null;
		}

		$receiver = $handler->items[0]->value;
		$class = $this->receiverClass($receiver, $profile);
		if ($class === null || !$this->reflectionProvider->hasClass($class)) {
			return null;
		}

		$method = $handler->items[1]->value->value;
		$target = $this->reflectionProvider->getClass($class);
		if (!$target->hasNativeMethod($method)) {
			return null;
		}

		return new Array_([
			new ArrayItem(
				$target->getNativeMethod($method)->isStatic()
					? new ClassConstFetch(new FullyQualified($target->getName()), 'class')
					: new New_(new FullyQualified($target->getName())),
			),
			new ArrayItem(new String_($method)),
		]);
	}

	private function receiverClass(Expr $receiver, string $profile): ?string
	{
		if ($receiver instanceof String_) {
			return ltrim($receiver->value, '\\');
		}

		if ($receiver instanceof ClassConstFetch && $receiver->class instanceof Name) {
			return $receiver->class->toString();
		}

		if ($receiver instanceof New_ && $receiver->class instanceof Name) {
			return $receiver->class->toString();
		}

		if (
			!$receiver instanceof MethodCall
			|| !$receiver->var instanceof Variable
			|| $receiver->var->name !== 'this'
			|| !$receiver->name instanceof Identifier
		) {
			return null;
		}

		$argument = $receiver->getRawArgs()[0] ?? null;
		$value = $argument instanceof Node\Arg ? $argument->value : null;
		$name = $value instanceof String_ ? $value->value : null;
		if ($name === null && $value instanceof ClassConstFetch && $value->class instanceof Name) {
			$name = $value->class->toString();
		}

		$method = strtolower($receiver->name->toString());
		if ($name === null) {
			return null;
		}

		if ($method === 'getbytype') {
			return ltrim($name, '\\');
		}

		if ($method !== 'getservice') {
			return null;
		}

		$type = $this->registry->getServiceType($name, true, [$profile]);
		$classes = $type !== null ? $type->getObjectClassNames() : [];

		return count($classes) === 1 ? $classes[0] : null;
	}

	private function factory(string $file, string $method): ?ClassMethod
	{
		if (!isset($this->methods[$file])) {
			$this->methods[$file] = [];
			$code = file_get_contents($file);
			try {
				$statements = is_string($code) ? (new ParserFactory())->createForHostVersion()->parse($code) : null;
			} catch (Error $e) {
				$statements = null;
			}

			foreach ((new NodeFinder())->findInstanceOf($statements ?? [], ClassMethod::class) as $node) {
				$this->methods[$file][] = $node;
			}
		}

		foreach ($this->methods[$file] as $node) {
			if ($node->name->toLowerString() === strtolower($method)) {
				return $node;
			}
		}

		return null;
	}

}
