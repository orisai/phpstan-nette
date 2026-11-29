<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use OriPhpstan\Nette\Component\Model\EventSenders;
use OriPhpstan\Nette\Tracing\Compose\CallableTarget;
use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Compose\HandlerArguments;
use OriPhpstan\Nette\Tracing\Compose\ValueId;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\UnionType;
use PHPStan\Reflection\ReflectionProvider;
use function count;
use function implode;
use function is_string;
use function max;

// The events TracedFormShapes fires stand for Nette firing them: each handler is handed the object at the positions the
// event passes it at by EventSenders::handlerPositions(), the decision the handler's own answer uses, and nothing the
// trace knows elsewhere (a form's values are no object of the trace).
final class FiredHandlerArguments implements HandlerArguments
{

	private const UNKNOWN = "\0unknown";

	private EventSenders $senders;

	private ReflectionProvider $reflectionProvider;

	private Frame $firing;

	/** @var array<string, string> */
	private array $objects;

	/** @var array<string, list<Arg>> */
	private array $arguments = [];

	/** @var array<string, true> */
	private array $readFiles = [];

	/**
	 * @param array<string, string> $objects
	 */
	public function __construct(
		EventSenders $senders,
		ReflectionProvider $reflectionProvider,
		Frame $firing,
		array $objects
	)
	{
		$this->senders = $senders;
		$this->reflectionProvider = $reflectionProvider;
		$this->firing = $firing;
		$this->objects = $objects;
	}

	public function of(CallableTarget $handler, $event, Frame $frame): ?array
	{
		if (
			$frame !== $this->firing
			|| !$event->var instanceof Variable
			|| !is_string($event->var->name)
			|| !isset($this->objects[$event->var->name])
			|| !$event->name instanceof Identifier
		) {
			return null;
		}

		$local = $event->var->name;
		$name = $event->name->toString();
		$class = ValueId::allocatedClass($this->objects[$local]);
		foreach ($this->senders->readFiles($class, $name) as $file) {
			$this->readFiles[$file] = true;
		}

		$positions = $this->senders->positionsFor($class, $name, $this->parameters($handler));
		$key = $local . "\0" . $name . "\0" . implode(',', $positions);
		if (isset($this->arguments[$key])) {
			return $this->arguments[$key];
		}

		$arguments = [];
		$bound = [];
		foreach ($positions as $position) {
			$bound[$position] = true;
		}

		for ($position = 0, $count = $positions === [] ? 0 : max($positions) + 1; $position < $count; $position++) {
			$arguments[] = new Arg(new Variable(isset($bound[$position]) ? $local : self::UNKNOWN));
		}

		return $this->arguments[$key] = $arguments;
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

	/**
	 * @return list<string|false|null>|null
	 */
	private function parameters(CallableTarget $handler): ?array
	{
		$closure = $handler->getClosure();
		if ($closure !== null) {
			$types = [];
			foreach ($closure->params as $param) {
				$types[] = self::declaredClass($param);
			}

			return $types;
		}

		$method = $handler->getMethod();
		if ($method === null) {
			$class = $handler->getKind() === CallableTarget::OBJECT
				? $handler->getClass()
				: ($handler->getKind() === CallableTarget::STATIC
					&& $this->reflectionProvider->hasClass($handler->getClassName())
					? $this->reflectionProvider->getClass($handler->getClassName())
					: null);
			$native = $class === null ? null : $class->getNativeReflection();
			$method = $native !== null && $native->hasMethod($handler->getName())
				? $native->getMethod($handler->getName())
				: null;
		}

		return $method === null ? null : EventSenders::parameterTypes($method);
	}

	/**
	 * @return string|false|null
	 */
	private static function declaredClass(Param $param)
	{
		$type = $param->type instanceof NullableType ? $param->type->type : $param->type;
		if ($type instanceof UnionType && count($type->types) === 2) {
			[$first, $second] = $type->types;
			if ($first instanceof Identifier && $first->toLowerString() === 'null') {
				$type = $second;
			} elseif ($second instanceof Identifier && $second->toLowerString() === 'null') {
				$type = $first;
			}
		}

		if ($type === null) {
			return null;
		}

		return $type instanceof Name && !$type->isSpecialClassName() ? $type->toString() : false;
	}

}
