<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use Nette\ComponentModel\IComponent;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function substr;

// The expressions of the file a worker analyses whose type may refine a fact of the syntactic extraction: the receiver of
// an add, a written value, a handed argument and the receiver of a call handed one, by their position.
final class TypedAddSites
{

	// An object of no known class (`object`, an interface-less accessory), which may be any container.
	public const OBJECT = 'o';

	// `mixed` a component gives (a call, a property or an element of one), which may be a container.
	public const COMPONENT_MIXED = 'm';

	// `mixed` nothing connects with components, which counts as no container (ruling of 2026-11-24).
	public const UNRELATED = 'x';

	private string $file = '';

	/** @var array<string, true> */
	private array $wanted = [];

	/**
	 * @param list<list<list<string>>> $sites
	 */
	public function expect(string $file, array $sites): void
	{
		$this->file = $file;
		$this->wanted = [];
		foreach ($sites as $factSites) {
			foreach ($factSites as $site) {
				foreach ($site as $key) {
					$this->wanted[substr($key, 1)] = true;
				}
			}
		}
	}

	public function expectsAny(): bool
	{
		return $this->wanted !== [];
	}

	public function wanted(string $file, Expr $expr): ?string
	{
		if ($file !== $this->file || $this->wanted === []) {
			return null;
		}

		$key = self::key($expr);

		return $key !== null && isset($this->wanted[$key]) ? $key : null;
	}

	public static function key(Expr $expr): ?string
	{
		$start = $expr->getStartFilePos();
		$end = $expr->getEndFilePos();

		return $start < 0 || $end < 0 ? null : $start . ':' . $end;
	}

	// The classes an object the expression may be is one of ([] where it is no object), an object of no known class, or
	// `mixed` given by a component or by anything else; null where a variable holds `mixed`, whose origin the syntax
	// follows.

	/**
	 * @return list<string>|self::OBJECT|self::COMPONENT_MIXED|self::UNRELATED|null
	 */
	public static function describe(Expr $expr, Type $type, Scope $scope)
	{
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

		if ($expr instanceof Variable) {
			return null;
		}

		$receiver = self::receiverOf($expr);

		return $receiver !== null && (new ObjectType(IComponent::class))->isSuperTypeOf(
			$scope->getType($receiver),
		)->yes()
			? self::COMPONENT_MIXED
			: self::UNRELATED;
	}

	// The object a call, a property or an element is read from, whose `mixed` it may be.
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
