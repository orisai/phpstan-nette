<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Adds\ComponentAddExtractor;
use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Adds\TypedAddSites;
use OriPhpstan\Trace\Support\TestCode;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Unset_;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Generic\TemplateType;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_values;
use function count;
use function in_array;
use function strrpos;
use function strtolower;
use function substr;

/**
 * @phpstan-import-type Described from ComponentRemovals
 * @phpstan-import-type Fed from ComponentRemovals
 * @phpstan-import-type Removal from ComponentRemovals
 * @phpstan-import-type Receiver from ComponentAddExtractor
 *
 * @implements Collector<Node, non-empty-list<Removal>>
 */
// Every operation of an analysed file that may detach a component from its parent, with the classes PHPStan's types
// allow for the object it detaches from and the child it detaches (ComponentRemovals): removeComponent(), offsetUnset()
// and unset($x[…]) on a value that may be an object, setParent() with a parent that may be null, a method called by a
// name that is not known, an array callable with such a name, and a string naming a detaching method written into an
// array with an object. An object typed `mixed` follows the rulings on explicit and implicit `mixed` as the adds do: a
// declared `mixed` is data, an untyped value counts only in component context (TypedAddSites::describe() for an
// expression, the syntax's origins of a variable and ComponentAdds::untypedMayBeContainer()), and an untyped parameter
// with no component shown waits for the calls giving it one (Fed). In a project, test code is not counted, as for the
// adds (component.adds.fromTests).
final class ComponentRemovalCollector implements Collector
{

	private bool $enabled;

	private TestCode $testCode;

	private ReflectionProvider $reflectionProvider;

	private ComponentAdds $adds;

	private Parser $parser;

	private ?string $analysed = null;

	/** @var array<string, array<string, Receiver>> by the file holding the code */
	private array $receivers = [];

	private ?ComponentAdds $local = null;

	public function __construct(
		bool $enabled,
		TestCode $testCode,
		ReflectionProvider $reflectionProvider,
		ComponentAdds $adds,
		Parser $parser
	)
	{
		$this->enabled = $enabled;
		$this->testCode = $testCode;
		$this->reflectionProvider = $reflectionProvider;
		$this->adds = $adds;
		$this->parser = $parser;
	}

	public function getNodeType(): string
	{
		return Node::class;
	}

	/**
	 * @return non-empty-list<Removal>|null
	 */
	public function processNode(Node $node, Scope $scope): ?array
	{
		if (
			!$node instanceof MethodCall
			&& !$node instanceof NullsafeMethodCall
			&& !$node instanceof StaticCall
			&& !$node instanceof Unset_
			&& !$node instanceof Array_
			&& !$node instanceof Assign
		) {
			return null;
		}

		if (!$this->enabled || $this->testCode->isExcluded($scope->getFile())) {
			return null;
		}

		$removals = $this->removals($node, $scope);
		if ($removals === []) {
			return null;
		}

		$trait = $scope->isInTrait() ? $scope->getTraitReflection()->getFileName() : null;
		if ($trait !== null) {
			foreach ($removals as $index => $removal) {
				$removal[4] = $trait;
				$removals[$index] = $removal;
			}
		}

		return $removals;
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall|Unset_|Array_|Assign $node
	 * @return list<Removal>
	 */
	private function removals(Node $node, Scope $scope): array
	{
		$line = $node->getStartLine();
		if ($node instanceof Assign) {
			if (
				!$node->var instanceof ArrayDimFetch
				|| !$node->expr instanceof String_
				|| !self::isDetaching($node->expr->value)
			) {
				return [];
			}

			$array = $node->var->var;
			$type = $scope->getType($array);
			[$receivers, $fed] = $type instanceof MixedType
				? $this->receiver($array, $scope)
				: [$this->described($type->getIterableValueType()), null];

			return self::removal(ComponentRemovals::DYNAMIC, $line, $receivers, $fed);
		}

		if ($node instanceof Unset_) {
			$removals = [];
			foreach ($node->vars as $var) {
				if (!$var instanceof ArrayDimFetch) {
					continue;
				}

				[$receivers, $fed] = $this->receiver($var->var, $scope);
				foreach (self::removal(ComponentRemovals::UNSET, $line, $receivers, $fed) as $removal) {
					$removals[] = $removal;
				}
			}

			return $removals;
		}

		if ($node instanceof Array_) {
			return [...$this->callable($node, $scope), ...$this->namedInArray($node, $scope)];
		}

		$names = $node->name instanceof Identifier
			? [$node->name->toLowerString()]
			: self::names($scope->getType($node->name));
		if (!self::mayDetach($names)) {
			return [];
		}

		if ($node instanceof StaticCall) {
			if (!$scope->isInClass()) {
				return [];
			}

			$receiver = [[ComponentRemovals::describeClass($scope->getClassReflection())], null];
		} else {
			$receiver = $this->receiver($node->var, $scope);
		}

		if ($receiver === [[], null]) {
			return [];
		}

		$args = $node->isFirstClassCallable() || $node->isPartialFunctionApplication()
			? null
			: array_values(
				$node->getArgs(),
			);

		return $this->called($names, $receiver, $args, $line, $scope);
	}

	// `[$object, $name]`: the method of the object a name that is not known, or a detaching one, names.

	/**
	 * @return list<Removal>
	 */
	private function callable(Array_ $array, Scope $scope): array
	{
		if (count($array->items) !== 2) {
			return [];
		}

		[$object, $method] = $array->items;
		if ($object->key !== null || $method->key !== null || $object->unpack || $method->unpack) {
			return [];
		}

		$methodType = $scope->getType($method->value);
		$names = self::names($methodType);
		if ($methodType->isString()->no() || !self::mayDetach($names)) {
			return [];
		}

		$objectType = $scope->getType($object->value);
		$receiver = $this->receiver($object->value, $scope);
		if (
			$receiver[0] !== null
			&& !ComponentAdds::isData($objectType)
			&& !$objectType->isString()->no()
			&& $scope->isInClass()
		) {
			$receiver[0][] = ComponentRemovals::describeClass($scope->getClassReflection());
		}

		if ($receiver === [[], null]) {
			return [];
		}

		return $this->called(
			$names,
			$receiver,
			null,
			$array->getStartLine(),
			$scope,
		);
	}

	// A string naming a detaching method among the items of an array holding something that may be an object, which a
	// callable may be made of later (coordinator's default of 2026-12-06): one removal of any name for each such item.
	// The callable `[$object, 'removeComponent']` itself is a call (callable()).

	/**
	 * @return list<Removal>
	 */
	private function namedInArray(Array_ $array, Scope $scope): array
	{
		$named = false;
		foreach ($array->items as $item) {
			$named = $named || ($item->value instanceof String_ && self::isDetaching($item->value->value));
		}

		[$object, $method] = count($array->items) === 2 ? $array->items : [null, null];
		if (
			!$named
			|| (
				$object !== null
				&& $method !== null
				&& $method->value instanceof String_
				&& $object->key === null
				&& $method->key === null
				&& !$object->unpack
			)
		) {
			return [];
		}

		$removals = [];
		foreach ($array->items as $item) {
			if ($item->value instanceof String_ || $item->unpack) {
				continue;
			}

			[$receivers, $fed] = $this->receiver($item->value, $scope);
			foreach (self::removal(ComponentRemovals::DYNAMIC, $array->getStartLine(), $receivers, $fed) as $removal) {
				$removals[] = $removal;
			}
		}

		return $removals;
	}

	/**
	 * @param list<string>|null $names lowercase, null where not known
	 * @param array{list<Described>|null, Fed|null} $receiver
	 * @param list<Arg>|null $args null where not known
	 * @return list<Removal>
	 */
	private function called(?array $names, array $receiver, ?array $args, int $line, Scope $scope): array
	{
		[$receivers, $fed] = $receiver;
		if ($names === null) {
			return [[ComponentRemovals::DYNAMIC, $line, $receivers, null, null, $fed, null]];
		}

		$first = $args === null ? null : self::first($args);
		$removals = [];
		foreach ($names as $name) {
			if ($name === 'removecomponent') {
				[$children, $childFed] = $first === null ? [null, null] : $this->receiver($first, $scope);
				$removals[] = [ComponentRemovals::REMOVE, $line, $receivers, $children, null, $fed, $childFed];
			} elseif ($name === 'offsetunset') {
				$removals[] = [ComponentRemovals::UNSET, $line, $receivers, null, null, $fed, null];
			} elseif (
				$name === 'setparent'
				&& ($first === null || !$scope->getType($first)->isNull()->no())
			) {
				$removals[] = [ComponentRemovals::DETACH, $line, $receivers, null, null, $fed, null];
			}
		}

		return $removals;
	}

	/**
	 * @param ComponentRemovals::REMOVE|ComponentRemovals::UNSET|ComponentRemovals::DETACH|ComponentRemovals::DYNAMIC $kind
	 * @param list<Described>|null $receivers
	 * @param Fed|null $fed
	 * @return list<Removal>
	 */
	private static function removal(string $kind, int $line, ?array $receivers, ?array $fed): array
	{
		return $receivers === [] && $fed === null ? [] : [[$kind, $line, $receivers, null, null, $fed, null]];
	}

	// The classes the object an expression gives may be ([] where none; null where any) and, where it may be none but
	// the object an untyped parameter is given, that parameter. A declared `mixed` is data; an untyped value counts only
	// in component context: an expression read from a component (TypedAddSites::describe()), a variable by the origins
	// the syntax follows as for the adds (ComponentAdds::untypedMayBeContainer()), and where nothing shows a component, an
	// untyped parameter of a method or a function (not of a closure, whose callers are not known) is what the calls
	// proved to give it a component give it.

	/**
	 * @return array{list<Described>|null, Fed|null}
	 */
	private function receiver(Expr $expr, Scope $scope): array
	{
		$type = $scope->getType($expr);
		if (!$type instanceof MixedType || $type instanceof TemplateType) {
			return [$this->described($type), null];
		}

		if (ComponentAdds::isData($type)) {
			return [[], null];
		}

		if (!$expr instanceof Variable) {
			return [TypedAddSites::describe($expr, $type, $scope) === TypedAddSites::COMPONENT_MIXED ? null : [], null];
		}

		$key = TypedAddSites::key($expr);
		$receiver = $key === null ? null : $this->receiversOf($scope)[$key] ?? null;
		if ($receiver === null) {
			return [null, null];
		}

		[$class, $member, $origins, $parameter] = $receiver;
		$local = $this->local ??= $this->adds->local();
		$container = $local->untypedMayBeContainer($class, $member, $origins);
		if ($scope instanceof DependencyTracker) {
			foreach ($local->bodiesRead() as $bodyFile) {
				$scope->trackValueDependency(ComponentTreeValueExtension::class, $bodyFile);
			}
		}

		if ($container) {
			return [null, null];
		}

		if ($parameter === null) {
			return [[], null];
		}

		if ($scope->isInClass()) {
			return [
				[], [strtolower($parameter[0]), $parameter[1], ComponentRemovals::describeClass(
					$scope->getClassReflection(),
				)[1]]];
		}

		return [[], [strtolower($parameter[0]), $parameter[1], []]];
	}

	/**
	 * @return array<string, Receiver>
	 */
	private function receiversOf(Scope $scope): array
	{
		if ($this->analysed !== $scope->getFile()) {
			$this->analysed = $scope->getFile();
			$this->receivers = [];
			$this->local = null;
		}

		$file = $scope->isInTrait() ? $scope->getTraitReflection()->getFileName() ?? '' : $scope->getFile();
		if (!isset($this->receivers[$file])) {
			try {
				$this->receivers[$file] = (new ComponentAddExtractor())->receivers($this->parser->parseFile($file));
			} catch (ParserErrorsException $e) {
				$this->receivers[$file] = [];
			}
		}

		return $this->receivers[$file];
	}

	// The argument of the first parameter: removeComponent()'s $component, setParent()'s $parent.

	/**
	 * @param list<Arg> $args
	 */
	private static function first(array $args): ?Expr
	{
		foreach ($args as $position => $arg) {
			if ($arg->unpack) {
				return null;
			}

			$name = $arg->name === null ? null : $arg->name->toLowerString();
			if ($name === null ? $position === 0 : $name === 'component' || $name === 'parent') {
				return $arg->value;
			}
		}

		return null;
	}

	/**
	 * @return list<string>|null
	 */
	private static function names(Type $type): ?array
	{
		$strings = $type->getConstantStrings();
		if ($strings === [] || !TypeCombinator::union(...$strings)->isSuperTypeOf($type)->yes()) {
			return null;
		}

		$names = [];
		foreach ($strings as $string) {
			$names[] = strtolower($string->getValue());
		}

		return $names;
	}

	/**
	 * @param list<string>|null $names
	 */
	private static function mayDetach(?array $names): bool
	{
		if ($names === null) {
			return true;
		}

		foreach ($names as $name) {
			if (in_array($name, ComponentRemovals::DETACHING, true)) {
				return true;
			}
		}

		return false;
	}

	// A method name, or `Class::method`, naming a detaching method.
	private static function isDetaching(string $value): bool
	{
		$separator = strrpos($value, '::');
		$method = strtolower($separator === false ? $value : substr($value, $separator + 2));

		return in_array($method, ComponentRemovals::DETACHING, true);
	}

	/**
	 * @return list<Described>|null
	 */
	private function described(Type $type): ?array
	{
		return ComponentRemovals::describe($type, $this->reflectionProvider);
	}

}
