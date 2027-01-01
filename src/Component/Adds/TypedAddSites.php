<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use Nette\ComponentModel\IComponent;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ErrorType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function substr;

/**
 * The expressions of the file a worker analyses whose type may refine a fact of the syntactic extraction: the receiver
 * of an add, a written value, a handed argument and the receiver of a call handed one, by their position.
 */
final class TypedAddSites
{

	/** An object of no known class (`object`, an interface-less accessory), which may be any container. */
	public const OBJECT = 'o';

	/** `mixed` a component gives (a call, a property or an element of one), which may be a container. */
	public const COMPONENT_MIXED = 'm';

	/** `mixed` nothing connects with components, which counts as no container. */
	public const UNRELATED = 'x';

	/** What a site's key ends with where the items of its expression are typed instead of it. */
	public const ITEMS = '#';

	private string $file = '';

	/** @var array<string, true> */
	private array $wanted = [];

	/** @var array<string, list<string>> */
	private array $methods = [];

	/** @var array<string, true> */
	private array $profiled = [];

	/** @var array<string, true> the sites naming the class of a static call */
	private array $classNames = [];

	/** @var array<string, true> */
	private array $pending = [];

	/**
	 * @param list<list<list<string>>> $sites the sites of the facts the file keeps
	 * @param array<string, list<string>> $methods by receiver, the methods called on it whose run its types decide
	 * @param list<string> $profiled the classes the file's data profiles already
	 */
	public function expect(string $file, array $sites, array $methods = [], array $profiled = []): void
	{
		$this->file = $file;
		$this->wanted = [];
		$this->classNames = [];
		$this->methods = $methods;
		$this->profiled = [];
		$this->pending = [];
		foreach ($profiled as $className) {
			$this->profiled[$className] = true;
		}

		foreach ($sites as $factSites) {
			foreach ($factSites as $site) {
				foreach ($site as $key) {
					$this->wanted[substr($key, 1)] = true;
					if ($key[0] === 's') {
						$this->classNames[substr($key, 1)] = true;
					}
				}
			}
		}
	}

	/**
	 * @return list<string>
	 */
	public function methodsAt(string $key): array
	{
		return $this->methods[$key] ?? [];
	}

	/** Whether the class is profiled in the file's data for the first time. */
	public function profiles(string $className): bool
	{
		if (isset($this->profiled[$className])) {
			return false;
		}

		$this->profiled[$className] = true;

		return true;
	}

	/**
	 * Whether a read pending on the class is the first of this analysis of the file, whose data then carries the
	 * class's pending profile; a file analysed again in the same process sends it again.
	 */
	public function firstPending(string $file, string $className): bool
	{
		if ($file !== $this->file) {
			return true;
		}

		if (isset($this->pending[$className])) {
			return false;
		}

		$this->pending[$className] = true;

		return true;
	}

	/** Whether the site is the expression naming the class of a static call: an object or a class string. */
	public function namesClass(string $key): bool
	{
		return isset($this->classNames[$key]);
	}

	public function expectsAny(): bool
	{
		return $this->wanted !== [];
	}

	public function wanted(string $file, Expr $expr): ?string
	{
		if ($file !== $this->file || $this->wanted === []) {
			return null; // @codeCoverageIgnore the collector of the file's sites runs first
		}

		$key = self::key($expr);

		return $key !== null && isset($this->wanted[$key]) ? $key : null;
	}

	/** The key of the items of the expression where they are to be typed. */
	public function wantsItems(string $file, Expr $expr): ?string
	{
		$key = $file === $this->file ? self::key($expr) : null;

		return $key !== null && isset($this->wanted[$key . self::ITEMS]) ? $key . self::ITEMS : null;
	}

	public static function key(Expr $expr): ?string
	{
		$start = $expr->getStartFilePos();
		$end = $expr->getEndFilePos();

		return $start < 0 || $end < 0 ? null : $start . ':' . $end;
	}

	/**
	 * @param bool $items whether the type is of the items of the expression
	 * @return list<string>|self::OBJECT|self::COMPONENT_MIXED|self::UNRELATED|null the classes an object the expression
	 *   may be is one of ([] where it is no object), an object of no known class, or `mixed` given by a component or by
	 *   anything else; null where a variable or an element of one holds `mixed`, or it or a function gives
	 *   items of it, and for an expression PHPStan types as an error, whose origin the syntax follows
	 */
	public static function describe(
		Expr $expr,
		Type $type,
		Scope $scope,
		?ComponentAdds $adds = null,
		bool $items = false
	)
	{
		if (self::givesData($expr, $scope)) {
			return self::UNRELATED;
		}

		if (self::isOfError($expr, $scope)) {
			return null;
		}

		$object = TypeCombinator::intersect($type, new ObjectWithoutClassType());
		if ($object instanceof NeverType) {
			return [];
		}

		$classes = $object->getObjectClassNames();
		if ($classes !== []) {
			return $classes;
		}

		if (!$type instanceof MixedType) {
			return self::OBJECT;
		}

		// `mixed` items of a variable or of what a function gives may be of func_get_args(), which PHP declares so,
		// those of a receiver of no known type anything.
		$receiver = self::receiverOf($expr);
		if (
			$items
			&& (
				$expr instanceof Variable
				|| $expr instanceof FuncCall
				|| ($receiver !== null && !$scope->getType($receiver)->isObject()->yes())
			)
		) {
			return null;
		}

		if (ComponentAdds::isData($type)) {
			return self::UNRELATED;
		}

		$collection = $expr;
		while ($collection instanceof ArrayDimFetch) {
			$collection = $collection->var;
		}

		if (
			$collection instanceof Variable
			&& ($collection === $expr || !$scope->getType($collection)->isObject()->yes())
		) {
			return null;
		}

		// A declared untyped property, and an element of it, is data unless its writes show a component.
		if (
			$adds !== null
			&& ($collection instanceof PropertyFetch || $collection instanceof NullsafePropertyFetch)
			&& $collection->name instanceof Identifier
		) {
			$holds = $adds->propertyMayHold(
				TypeCombinator::removeNull($scope->getType($collection->var))->getObjectClassNames(),
				$collection->name->toString(),
				$items || $collection !== $expr,
			);
			if ($holds !== null) {
				return $holds ? self::COMPONENT_MIXED : self::UNRELATED;
			}
		}

		return $receiver !== null && (new ObjectType(IComponent::class))->isSuperTypeOf(
			$scope->getType($receiver),
		)->yes()
			? self::COMPONENT_MIXED
			: self::UNRELATED;
	}

	/** Whether PHPStan types the expression, or what it is read from, as an error. */
	private static function isOfError(Expr $expr, Scope $scope): bool
	{
		for ($read = $expr; $read !== null; $read = self::receiverOf($read)) {
			if ($scope->getType($read) instanceof ErrorType) {
				return true;
			}
		}

		return false;
	}

	/** Whether the expression is a call or a magic property read of nette's data getters on every receiver class. */
	private static function givesData(Expr $expr, Scope $scope): bool
	{
		$call = $expr instanceof MethodCall || $expr instanceof NullsafeMethodCall;
		if (
			!($call || $expr instanceof PropertyFetch || $expr instanceof NullsafePropertyFetch)
			|| !$expr->name instanceof Identifier
		) {
			return false;
		}

		$classes = $scope->getType($expr->var)->getObjectClassReflections();
		foreach ($classes as $class) {
			if (
				$call
					? !NetteDataGetters::returnsData($class, $expr->name->toString())
					: !NetteDataGetters::readsData($class, $expr->name->toString())
			) {
				return false;
			}
		}

		return $classes !== [];
	}

	/** The object a call, a property or an element is read from, whose `mixed` it may be. */
	public static function receiverOf(Expr $expr): ?Expr
	{
		return $expr instanceof MethodCall || $expr instanceof NullsafeMethodCall
			|| $expr instanceof PropertyFetch || $expr instanceof NullsafePropertyFetch || $expr instanceof ArrayDimFetch
			? $expr->var
			: null;
	}

	public static function mayBeComponent(Type $type): bool
	{
		return !(new ObjectType(IComponent::class))->isSuperTypeOf($type)->no();
	}

}
