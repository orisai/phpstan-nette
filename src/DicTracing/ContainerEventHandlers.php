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
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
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
use function strtolower;
use const PREG_OFFSET_CAPTURE;
use const PREG_SET_ORDER;

// Handlers the DI container appends to an event of a service of the class: a setup such as
// `- '$onStartup[]' = [@handler, started]` compiles into the service's factory method of the compiled container as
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
		foreach ($this->registry->getServicesOfClass($class->getName()) as [$profile, $service, $file]) {
			if (!in_array($file, $files, true)) {
				$files[] = $file;
			}

			$method = Container::getMethodName($service);
			$frame = null;
			foreach ($this->appends($file)[strtolower($method)] ?? [] as $append) {
				if ($append[0] !== $event) {
					continue;
				}

				$handler = $this->handler($append, $profile);
				if ($handler !== null) {
					$frame ??= new Frame(
						$class,
						$class,
						$method,
						$file,
						$file . ':' . $method,
						new ClassMethod($method),
					);
					$handlers[] = [$handler, $frame];
				}
			}
		}

		return new AppendedHandlers($handlers, $files);
	}

	/**
	 * @param array{string, string, string, string} $append
	 */
	private function handler(array $append, string $profile): ?Expr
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

		return new Array_([
			new ArrayItem(
				$target->getNativeMethod($method)->isStatic()
					? new ClassConstFetch(new FullyQualified($target->getName()), 'class')
					: new New_(new FullyQualified($target->getName())),
			),
			new ArrayItem(new String_($method)),
		]);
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

		$lookup = strtolower($receiver->name->toString());
		if ($name === null || !in_array($lookup, ['getbytype', 'getservice'], true)) {
			return null;
		}

		return $lookup === 'getbytype' ? ['class', ltrim($name, '\\'), $method] : ['service', $name, $method];
	}

	/**
	 * The appends of each factory method of a compiled container, as plain facts: the event, the kind of the receiver, the
	 * receiver and the method. Only the appended expressions are parsed, and none is kept.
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
				'~^\t\t\$service->(on[A-Z]\w*)\[\] = (.+?);$~ms',
				$code,
				$matches,
				PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
			) > 0
			&& preg_match_all(
				'~^\tpublic function (createService\w+)\(~m',
				$code,
				$methods,
				PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
			) > 0
		) {
			$parser = (new ParserFactory())->createForHostVersion();
			$m = -1;
			foreach ($matches as [, [$event], [$expression, $offset]]) {
				while (isset($methods[$m + 1]) && $methods[$m + 1][0][1] < $offset) {
					$m++;
				}

				if ($m < 0) {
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
					$appends[strtolower($methods[$m][1][0])][] = [$event, ...$callable];
				}
			}
		}

		return $this->appends[$file] = $appends;
	}

}
