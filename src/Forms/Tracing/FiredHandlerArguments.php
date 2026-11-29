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
use function array_keys;
use function count;
use function is_string;
use function ksort;
use function max;

// The events TracedFormShapes fires stand for Nette firing them: each handler is handed the object at the positions the
// event passes it at by EventSenders::handlerPositions(), the decision the handler's own answer uses, the object's form
// where the event gives it instead (EventSenders::formPositionsFor(), a button's onClick), and nothing the trace knows
// elsewhere (a form's values are no object of the trace).
final class FiredHandlerArguments implements HandlerArguments
{

	private const UNKNOWN = "\0unknown";

	private EventSenders $senders;

	private ReflectionProvider $reflectionProvider;

	private Frame $firing;

	/** @var array<string, string> */
	private array $objects;

	/** @var array<string, string> */
	private array $forms;

	/** @var array<string, list<Arg>> */
	private array $arguments = [];

	/** @var array<string, true> */
	private array $readFiles = [];

	/**
	 * @param array<string, string> $objects
	 * @param array<string, string> $forms the local holding the form of an object's local
	 */
	public function __construct(
		EventSenders $senders,
		ReflectionProvider $reflectionProvider,
		Frame $firing,
		array $objects,
		array $forms = []
	)
	{
		$this->senders = $senders;
		$this->reflectionProvider = $reflectionProvider;
		$this->firing = $firing;
		$this->objects = $objects;
		$this->forms = $forms;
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

		$parameters = $this->parameters($handler);
		$bound = [];
		foreach ($this->senders->positionsFor($class, $name, $parameters) as $position) {
			$bound[$position] = $local;
		}

		foreach ($this->senders->formPositionsFor($class, $name, $parameters) as $position) {
			$bound[$position] = $this->forms[$local] ?? self::UNKNOWN;
		}

		ksort($bound);
		$key = $local . "\0" . $name;
		foreach ($bound as $position => $value) {
			$key .= "\0" . $position . '=' . $value;
		}

		if (isset($this->arguments[$key])) {
			return $this->arguments[$key];
		}

		$arguments = [];
		for ($position = 0, $count = $bound === [] ? 0 : max(array_keys($bound)) + 1; $position < $count; $position++) {
			$arguments[] = new Arg(new Variable($bound[$position] ?? self::UNKNOWN));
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
