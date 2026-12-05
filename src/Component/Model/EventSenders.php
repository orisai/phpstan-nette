<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Model;

use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionClass;
use ReflectionFunctionAbstract;
use ReflectionNamedType;
use Throwable;
use function array_key_exists;
use function array_values;
use function is_string;
use function ksort;
use function spl_object_id;
use function strtolower;

// Which arguments of an `on*` event are the object the handler was registered on (its sender). Read from the code
// firing the event: every `$this->onFoo(…)` (SmartObject's magic call) and `Arrays::invoke($this->onFoo, …)` in the
// object's class and its ancestors up to the class declaring the property, their traits included, passes `$this` at the
// same positions, and the property is read nowhere else but by `count()`, `isset()`, `empty()`, `??` and writes. The events
// nette/forms dispatches by the handler's parameter types (Container::resolveHandlerArguments()) are a table:
// `onSuccess` and `onValidate` give the form to the first parameter, on nette/forms 3.3 to either of the first two
// whose type the form is; `onClick` gives the button's form to such a parameter of a type the form is, else the button,
// and `onInvalidClick` the button to the first.
final class EventSenders
{

	private const DISPATCHED = [
		'nette\forms\form' => ['onSuccess' => true],
		'nette\forms\container' => ['onValidate' => true],
		'nette\forms\controls\submitbutton' => ['onClick' => true, 'onInvalidClick' => false],
	];

	// Form::invokeHandlers() checks the form before the button it fires onClick of.
	private const FORM_FIRST = ['nette\forms\controls\submitbutton' => ['onClick' => true]];

	private const FORM = 'Nette\Forms\Form';

	private const RESOLVING_CONTAINER = 'Nette\Forms\Container';

	private ReflectionProvider $reflectionProvider;

	private Parser $parser;

	/** @var array<string, list<int>> */
	private array $positions = [];

	/** @var array<string, list<string>> */
	private array $files = [];

	public function __construct(ReflectionProvider $reflectionProvider, Parser $parser)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->parser = $parser;
	}

	/**
	 * @return list<int>
	 */
	public function positions(string $class, string $event): array
	{
		$key = strtolower($class) . "\0" . $event;
		if (!isset($this->positions[$key])) {
			[$this->positions[$key], $this->files[$key]] = $this->compute($class, $event);
		}

		return $this->positions[$key];
	}

	// The positions of the handler's parameters that receive the object: those the event passes it at, and of an event
	// nette/forms dispatches by the parameter types only those Container::resolveHandlerArguments() gives it to - an
	// untyped first parameter or one whose declared class the object is an instance of; any other gets the values.

	/**
	 * @return list<int>
	 */
	public function handlerPositions(string $class, string $event, ReflectionFunctionAbstract $handler): array
	{
		return $this->positionsFor($class, $event, self::parameterTypes($handler));
	}

	// handlerPositions() of a handler given by the declared class of each parameter (null untyped, false of another
	// type), or by null where its parameters are not known: of an event dispatched by type such a handler is given none.

	/**
	 * @param list<string|false|null>|null $parameters
	 * @return list<int>
	 */
	public function positionsFor(string $class, string $event, ?array $parameters): array
	{
		$positions = $this->positions($class, $event);
		if (!$this->dispatchesByType($class, $event)) {
			return $positions;
		}

		if ($parameters === null) {
			return [];
		}

		$typed = [];
		foreach ($positions as $position) {
			if (!array_key_exists($position, $parameters)) {
				continue;
			}

			$type = $parameters[$position];
			if ($type === null) {
				if ($position === 0) {
					$typed[] = $position;
				}

				continue;
			}

			if (
				$type !== false
				&& $this->reflectionProvider->hasClass($class)
				&& $this->reflectionProvider->getClass($class)->is($type)
				&& !($this->givesForm($class, $event) && $this->isFormType($type))
			) {
				$typed[] = $position;
			}
		}

		return $typed;
	}

	// The positions of the handler's parameters that receive the form of the object instead: of an event whose
	// dispatch checks the form first (a button's onClick through Form::invokeHandlers()), a parameter of a class the
	// form is an instance of, or a form subclass.

	/**
	 * @param list<string|false|null>|null $parameters
	 * @return list<int>
	 */
	public function formPositionsFor(string $class, string $event, ?array $parameters): array
	{
		if ($parameters === null || !$this->givesForm($class, $event)) {
			return [];
		}

		$positions = [];
		foreach ($this->positions($class, $event) as $position) {
			$type = $parameters[$position] ?? null;
			if (is_string($type) && $this->isFormType($type)) {
				$positions[] = $position;
			}
		}

		return $positions;
	}

	/**
	 * @return list<string|false|null>
	 */
	public static function parameterTypes(ReflectionFunctionAbstract $handler): array
	{
		$types = [];
		foreach ($handler->getParameters() as $parameter) {
			$type = $parameter->getType();
			$types[] = $type === null
				? null
				: ($type instanceof ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : false);
		}

		return $types;
	}

	// Whether nette/forms gives the object to a parameter by its declared type (resolveHandlerArguments()): an untyped
	// first parameter or one whose type the object is an instance of.
	public function dispatchesByType(string $class, string $event): bool
	{
		if (!$this->reflectionProvider->hasClass($class)) {
			return false;
		}

		$native = $this->reflectionProvider->getClass($class)->getNativeReflection();

		return $native->hasProperty($event)
			&& isset(self::DISPATCHED[strtolower(
				$native->getProperty($event)->getDeclaringClass()->getName(),
			)][$event]);
	}

	// Whether the event gives a parameter the form of the object it is fired on (formPositionsFor()).
	public function givesForm(string $class, string $event): bool
	{
		if (!$this->reflectionProvider->hasClass($class)) {
			return false;
		}

		$native = $this->reflectionProvider->getClass($class)->getNativeReflection();

		return $native->hasProperty($event)
			&& isset(self::FORM_FIRST[strtolower(
				$native->getProperty($event)->getDeclaringClass()->getName(),
			)][$event]);
	}

	private function isFormType(string $type): bool
	{
		if (!$this->reflectionProvider->hasClass($type) || !$this->reflectionProvider->hasClass(self::FORM)) {
			return false;
		}

		return $this->reflectionProvider->getClass(self::FORM)->is($type)
			|| $this->reflectionProvider->getClass($type)->is(self::FORM);
	}

	/**
	 * @return list<string>
	 */
	public function readFiles(string $class, string $event): array
	{
		$this->positions($class, $event);

		return $this->files[strtolower($class) . "\0" . $event];
	}

	/**
	 * @return array{list<int>, list<string>}
	 */
	private function compute(string $className, string $event): array
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return [[], []];
		}

		$native = $this->reflectionProvider->getClass($className)->getNativeReflection();
		if (!$native->hasProperty($event)) {
			return [[], []];
		}

		$property = $native->getProperty($event);
		if (!$property->isPublic() || $property->isStatic()) {
			return [[], []];
		}

		$declaring = $property->getDeclaringClass();
		$dispatched = self::DISPATCHED[strtolower($declaring->getName())][$event] ?? null;
		if ($dispatched !== null) {
			return [$dispatched && $this->resolvesByTypes() ? [0, 1] : [0], []];
		}

		$classes = [];
		for ($current = $native; $current !== false; $current = $current->getParentClass()) {
			self::withTraits($current, $classes);
			if ($current->getName() === $declaring->getName()) {
				break;
			}
		}

		$found = null;
		$files = [];
		foreach ($classes as $class) {
			$file = $class->getFileName();
			if ($file === false) {
				return [[], array_values($files)];
			}

			$files[$file] = $file;
			$node = $this->classNode($file, $class->getName());
			if ($node === null) {
				return [[], array_values($files)];
			}

			$sites = self::sites($node, $event, $native->hasMethod($event));
			if ($sites === null) {
				return [[], array_values($files)];
			}

			foreach ($sites as $positions) {
				if ($found !== null && $found !== $positions) {
					return [[], array_values($files)];
				}

				$found = $positions;
			}
		}

		ksort($files);

		return [$found ?? [], array_values($files)];
	}

	private function resolvesByTypes(): bool
	{
		return $this->reflectionProvider->hasClass(self::RESOLVING_CONTAINER)
			&& $this->reflectionProvider->getClass(self::RESOLVING_CONTAINER)
			->getNativeReflection()
			->hasMethod('resolveHandlerArguments');
	}

	/**
	 * @param ReflectionClass<*> $class
	 * @param array<string, ReflectionClass<*>> $classes
	 */
	private static function withTraits(ReflectionClass $class, array &$classes): void
	{
		$classes[strtolower($class->getName())] = $class;
		foreach ($class->getTraits() as $trait) {
			if (!isset($classes[strtolower($trait->getName())])) {
				self::withTraits($trait, $classes);
			}
		}
	}

	private function classNode(string $file, string $name): ?ClassLike
	{
		try {
			$stmts = $this->parser->parseFile($file);
		} catch (Throwable $e) {
			return null;
		}

		foreach ((new NodeFinder())->findInstanceOf($stmts, ClassLike::class) as $node) {
			if (strtolower((string) DeclaredNames::ofClass($node)) === strtolower($name)) {
				return $node;
			}
		}

		return null;
	}

	// The positions of `$this` of each site firing the event, null where the property is read in a way that may fire it
	// otherwise.

	/**
	 * @return list<list<int>>|null
	 */
	private static function sites(ClassLike $class, string $event, bool $isMethod): ?array
	{
		$finder = new NodeFinder();
		$sites = [];
		$allowed = [];
		foreach ($finder->find($class->stmts, static fn (Node $node): bool => true) as $node) {
			$arguments = null;
			if (
				!$isMethod
				&& $node instanceof MethodCall
				&& self::isThis($node->var)
				&& $node->name instanceof Identifier
				&& $node->name->toString() === $event
			) {
				$arguments = $node->args;
			} elseif (
				$node instanceof StaticCall
				&& $node->class instanceof Name
				&& strtolower($node->class->toString()) === 'nette\utils\arrays'
				&& $node->name instanceof Identifier
				&& $node->name->toLowerString() === 'invoke'
				&& isset($node->args[0])
				&& $node->args[0] instanceof Arg
				&& self::isEventFetch($node->args[0]->value, $event)
			) {
				$allowed[spl_object_id($node->args[0]->value)] = true;
				$arguments = [];
				foreach ($node->args as $index => $arg) {
					if ($index > 0) {
						$arguments[] = $arg;
					}
				}
			} elseif ($node instanceof Assign) {
				$target = $node->var instanceof ArrayDimFetch ? $node->var->var : $node->var;
				$allowed[spl_object_id($target)] = true;
			} elseif ($node instanceof Coalesce) {
				$allowed[spl_object_id($node->left)] = true;
			} elseif ($node instanceof Isset_ || $node instanceof Empty_) {
				foreach ($node instanceof Isset_ ? $node->vars : [$node->expr] as $inner) {
					$allowed[spl_object_id($inner)] = true;
				}
			} elseif (
				$node instanceof FuncCall
				&& $node->name instanceof Name
				&& $node->name->toLowerString() === 'count'
				&& isset($node->args[0])
				&& $node->args[0] instanceof Arg
			) {
				$allowed[spl_object_id($node->args[0]->value)] = true;
			}

			if ($arguments === null) {
				continue;
			}

			$positions = [];
			foreach (array_values($arguments) as $index => $arg) {
				if (!$arg instanceof Arg || $arg->unpack || $arg->name !== null) {
					return null;
				}

				if (self::isThis($arg->value)) {
					$positions[] = $index;
				}
			}

			$sites[] = $positions;
		}

		foreach ($finder->find(
			$class->stmts,
			static fn (Node $node): bool => self::isEventFetch($node, $event),
		) as $fetch) {
			if (!isset($allowed[spl_object_id($fetch)])) {
				return null;
			}
		}

		return $sites;
	}

	private static function isThis(Expr $expr): bool
	{
		return $expr instanceof Variable && $expr->name === 'this';
	}

	private static function isEventFetch(Node $node, string $event): bool
	{
		return $node instanceof PropertyFetch
			&& self::isThis($node->var)
			&& $node->name instanceof Identifier
			&& $node->name->toString() === $event;
	}

}
