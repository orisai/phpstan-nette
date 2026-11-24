<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\DicTracing;

use OriPhpstan\Nette\Dic\Metadata\MultiContainerRegistry;
use OriPhpstan\Nette\NetteTracing\AppendedHandlers;
use OriPhpstan\Nette\NetteTracing\EventHandlerSource;
use OriPhpstan\Nette\Tracing\Compose\Frame;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayItem;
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
use PhpParser\Node\Stmt\Expression;
use PhpParser\ParserFactory;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use function count;
use function file_get_contents;
use function in_array;
use function is_string;
use function ltrim;
use function preg_match_all;
use function serialize;
use function sha1;
use function strtolower;
use const PREG_OFFSET_CAPTURE;
use const PREG_SET_ORDER;

// Handlers the DI container appends to an event of what its factories create (a service's factory method, a generated
// factory's create()), for the class or a subclass of it: a setup such as `- '$onStartup[]' = [@handler, started]` compiles to
// `$service->onStartup[] = [$this->getService('handler'), 'started']`. A handler naming a service, a type or a class
// runs as a method of an object of that class; one the compiled code does not name that way (a closure, an expression)
// is not run.
final class ContainerEventHandlers implements EventHandlerSource
{

	private MultiContainerRegistry $registry;

	private ReflectionProvider $reflectionProvider;

	/** @var array<string, array<string, list<array{string, string, string, string}>>> */
	private array $appends = [];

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
		foreach ($this->registry->getContainerFilesByProfile() as $profile => $file) {
			foreach ($this->appends($file) as $produced => $appends) {
				if (!$this->produces($produced, $class->getName())) {
					continue;
				}

				if (!in_array($file, $files, true)) {
					$files[] = $file;
				}

				$frame = null;
				foreach ($appends as $append) {
					if ($append[0] !== $event) {
						continue;
					}

					$handler = $this->handler($append, $profile);
					if ($handler !== null) {
						$frame ??= new Frame(
							$class,
							$class,
							'create',
							$file,
							$file . ':' . $produced,
							new ClassMethod('create'),
						);
						$handlers[] = [$handler, $frame];
					}
				}
			}
		}

		return new AppendedHandlers($handlers, $files);
	}

	public function handlersValue(string $className, string $event): string
	{
		if (!$this->registry->isActive()) {
			return '';
		}

		$matched = [];
		foreach ($this->registry->getContainerFilesByProfile() as $profile => $file) {
			foreach ($this->appends($file) as $produced => $appends) {
				if (!$this->produces($produced, $className)) {
					continue;
				}

				$matched[] = [$profile, $file, $produced];
				foreach ($appends as $append) {
					if ($append[0] === $event) {
						$matched[] = [$append, $this->target($append, $profile)];
					}
				}
			}
		}

		return sha1(serialize($matched));
	}

	// The class a factory of the container creates is the traced class or a subclass of it.
	private function produces(string $produced, string $className): bool
	{
		$className = strtolower($className);
		if ($produced === $className) {
			return true;
		}

		if (!$this->reflectionProvider->hasClass($produced)) {
			return false;
		}

		$class = $this->reflectionProvider->getClass($produced);
		foreach ([...$class->getParentClassesNames(), ...$class->getNativeReflection()->getInterfaceNames()] as $name) {
			if (strtolower($name) === $className) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array{string, string, string, string} $append
	 */
	private function handler(array $append, string $profile): ?Expr
	{
		$target = $this->target($append, $profile);
		if ($target === null) {
			return null;
		}

		[$class, $static] = $target;

		return new Array_([
			new ArrayItem(
				$static
					? new ClassConstFetch(new FullyQualified($class), 'class')
					: new New_(new FullyQualified($class)),
			),
			new ArrayItem(new String_($append[3])),
		]);
	}

	/**
	 * @param array{string, string, string, string} $append
	 * @return array{string, bool}|null
	 */
	private function target(array $append, string $profile): ?array
	{
		[, $kind, $receiver, $method] = $append;
		$class = $receiver;
		if ($kind === 'service') {
			$type = $this->registry->getServiceType($receiver, true, [$profile]);
			$classes = $type !== null ? $type->getObjectClassNames() : [];
			$class = count($classes) === 1 ? $classes[0] : null;
		}

		if ($class === null || !$this->reflectionProvider->hasClass($class)) {
			return null;
		}

		$target = $this->reflectionProvider->getClass($class);
		if (!$target->hasNativeMethod($method)) {
			return null;
		}

		return [$target->getName(), $target->getNativeMethod($method)->isStatic()];
	}

	/**
	 * `[receiver, 'method']` naming the receiver: a service (`$this->getService()`), a type (`$this->getByType()`), a
	 * class, an instance created there.
	 *
	 * @return array{string, string, string}|null
	 */
	private static function callable(Expr $handler): ?array
	{
		if (
			!$handler instanceof Array_
			|| count($handler->items) !== 2
			|| !$handler->items[1]->value instanceof String_
		) {
			return null;
		}

		$receiver = $handler->items[0]->value;
		$method = $handler->items[1]->value->value;
		if ($receiver instanceof String_) {
			return ['class', ltrim($receiver->value, '\\'), $method];
		}

		if (
			($receiver instanceof ClassConstFetch || $receiver instanceof New_)
			&& $receiver->class instanceof Name
		) {
			return ['class', $receiver->class->toString(), $method];
		}

		// the container itself: `$this` in a factory method, `$this->container` in a generated factory's create()
		$container = $receiver instanceof MethodCall ? $receiver->var : null;
		if (
			$container instanceof PropertyFetch
			&& $container->name instanceof Identifier
			&& $container->name->toString() === 'container'
		) {
			$container = $container->var;
		}

		if (
			!$receiver instanceof MethodCall
			|| !$container instanceof Variable
			|| $container->name !== 'this'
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

		$lookup = strtolower($receiver->name->toString());
		if ($name === null || !in_array($lookup, ['getbytype', 'getservice'], true)) {
			return null;
		}

		return $lookup === 'getbytype' ? ['class', ltrim($name, '\\'), $method] : ['service', $name, $method];
	}

	/**
	 * The appends of a compiled container per class its factories create (a service's factory method, a generated
	 * factory's create()), as plain facts: the event, the kind of the receiver, the receiver and the method. Only the
	 * appended expressions are parsed, and none is kept.
	 *
	 * @return array<string, list<array{string, string, string, string}>>
	 */
	private function appends(string $file): array
	{
		if (isset($this->appends[$file])) {
			return $this->appends[$file];
		}

		$code = @file_get_contents($file);
		$appends = [];
		if (
			is_string($code)
			&& preg_match_all(
				'~^\s+\$service->(on[A-Z]\w*)\[\] = (.+?);$~ms',
				$code,
				$matches,
				PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
			) > 0
			&& preg_match_all(
				'~^\s+\$service = new \\\\?([\w\\\\]+)~m',
				$code,
				$creations,
				PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
			) > 0
		) {
			$parser = (new ParserFactory())->createForHostVersion();
			$c = -1;
			foreach ($matches as [, [$event], [$expression, $offset]]) {
				while (isset($creations[$c + 1]) && $creations[$c + 1][0][1] < $offset) {
					$c++;
				}

				if ($c < 0) {
					continue;
				}

				try {
					$statements = $parser->parse('<?php ' . $expression . ';');
				} catch (Error $e) {
					continue;
				}

				$statement = $statements[0] ?? null;
				$callable = $statement instanceof Expression ? self::callable($statement->expr) : null;
				if ($callable !== null) {
					$appends[strtolower($creations[$c][1][0])][] = [$event, ...$callable];
				}
			}
		}

		return $this->appends[$file] = $appends;
	}

}
