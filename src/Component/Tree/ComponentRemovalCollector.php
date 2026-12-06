<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Trace\Support\TestCode;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Unset_;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Reflection\ReflectionProvider;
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
 * @phpstan-import-type Removal from ComponentRemovals
 *
 * @implements Collector<Node, non-empty-list<Removal>>
 */
// Every operation of an analysed file that may detach a component from its parent, with the classes PHPStan's types
// allow for the object it detaches from and the child it detaches (ComponentRemovals): removeComponent(), offsetUnset()
// and unset($x[…]) on a value that may be an object, setParent() with a parent that may be null, a method called by a
// name that is not known, an array callable with such a name, and a string naming a detaching method (any object). In a
// project, test code is not counted, as for the adds (component.adds.fromTests).
final class ComponentRemovalCollector implements Collector
{

	private const DETACHING = ['removecomponent', 'offsetunset', 'setparent'];

	private bool $enabled;

	private TestCode $testCode;

	private ReflectionProvider $reflectionProvider;

	public function __construct(bool $enabled, TestCode $testCode, ReflectionProvider $reflectionProvider)
	{
		$this->enabled = $enabled;
		$this->testCode = $testCode;
		$this->reflectionProvider = $reflectionProvider;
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
			&& !$node instanceof String_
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
	 * @param MethodCall|NullsafeMethodCall|StaticCall|Unset_|Array_|String_ $node
	 * @return list<Removal>
	 */
	private function removals(Node $node, Scope $scope): array
	{
		$line = $node->getStartLine();
		if ($node instanceof String_) {
			return self::isDetaching($node->value) ? [[ComponentRemovals::DYNAMIC, $line, null, null]] : [];
		}

		if ($node instanceof Unset_) {
			$removals = [];
			foreach ($node->vars as $var) {
				if (!$var instanceof ArrayDimFetch) {
					continue;
				}

				$receivers = $this->described($scope->getType($var->var));
				if ($receivers !== []) {
					$removals[] = [ComponentRemovals::UNSET, $line, $receivers, null];
				}
			}

			return $removals;
		}

		if ($node instanceof Array_) {
			return $this->callable($node, $scope);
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

			$receivers = [ComponentRemovals::describeClass($scope->getClassReflection())];
		} else {
			$receivers = $this->described($scope->getType($node->var));
		}

		if ($receivers === []) {
			return [];
		}

		$args = $node->isFirstClassCallable() || $node->isPartialFunctionApplication()
			? null
			: array_values(
				$node->getArgs(),
			);

		return $this->called($names, $receivers, $args, $line, $scope);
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
		$receivers = $this->described($objectType);
		if ($receivers !== null && !$objectType->isString()->no() && $scope->isInClass()) {
			$receivers[] = ComponentRemovals::describeClass($scope->getClassReflection());
		}

		if ($receivers === []) {
			return [];
		}

		return $this->called(
			$names,
			$receivers,
			null,
			$array->getStartLine(),
			$scope,
		);
	}

	/**
	 * @param list<string>|null $names lowercase, null where not known
	 * @param list<Described>|null $receivers
	 * @param list<Arg>|null $args null where not known
	 * @return list<Removal>
	 */
	private function called(?array $names, ?array $receivers, ?array $args, int $line, Scope $scope): array
	{
		if ($names === null) {
			return [[ComponentRemovals::DYNAMIC, $line, $receivers, null]];
		}

		$first = $args === null ? null : self::first($args);
		$removals = [];
		foreach ($names as $name) {
			if ($name === 'removecomponent') {
				$removals[] = [
					ComponentRemovals::REMOVE,
					$line,
					$receivers,
					$first === null ? null : $this->described($scope->getType($first)),
				];
			} elseif ($name === 'offsetunset') {
				$removals[] = [ComponentRemovals::UNSET, $line, $receivers, null];
			} elseif (
				$name === 'setparent'
				&& ($first === null || !$scope->getType($first)->isNull()->no())
			) {
				$removals[] = [ComponentRemovals::DETACH, $line, $receivers, null];
			}
		}

		return $removals;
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
			if (in_array($name, self::DETACHING, true)) {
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

		return in_array($method, self::DETACHING, true);
	}

	/**
	 * @return list<Described>|null
	 */
	private function described(Type $type): ?array
	{
		return ComponentRemovals::describe($type, $this->reflectionProvider);
	}

}
