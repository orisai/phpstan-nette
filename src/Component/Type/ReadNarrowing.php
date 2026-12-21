<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Type;

use Nette\ComponentModel\IComponent;
use PHPStan\Type\ErrorType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use function count;
use function in_array;

/**
 * The type the rest of the analysis gives a read of a child, narrowed to the classes the component model proves; it
 * never replaces a better answer.
 */
final class ReadNarrowing
{

	/** @var list<ComponentTypeNarrowing> */
	private array $narrowings;

	/**
	 * @param list<ComponentTypeNarrowing> $narrowings
	 */
	public function __construct(array $narrowings)
	{
		$this->narrowings = $narrowings;
	}

	/** Whether a class set proves something: it names classes, none of them the component model's own IComponent. */
	public static function knows(Type $classes): bool
	{
		$names = TypeCombinator::removeNull($classes)->getObjectClassNames();

		return $names !== [] && !in_array(IComponent::class, $names, true);
	}

	/**
	 * Whether a join of classes has a branch whose class the component model does not know (its own IComponent) beside
	 * branches it knows: an area's answer standing for the known branches alone is narrower than the child.
	 *
	 * @param list<string> $classes
	 */
	public static function joinsUnknown(array $classes): bool
	{
		return count($classes) > 1 && in_array(IComponent::class, $classes, true);
	}

	/**
	 * The read's type narrowed to the classes, its nullability kept.
	 *
	 * @param bool $widen whether a class the type relates to none of may be added, false for a type the scope narrowed
	 * @return Type|null null when that narrows nothing
	 */
	public function narrowedRead(Type $would, Type $classes, bool $widen = true): ?Type
	{
		$nullable = !$would instanceof MixedType && !$would->isNull()->no();
		$narrowed = $this->narrowed(
			$nullable ? TypeCombinator::removeNull($would) : $would,
			TypeCombinator::removeNull($classes),
			$widen,
		);
		if ($narrowed === null) {
			return null;
		}

		return $nullable ? TypeCombinator::addNull($narrowed) : $narrowed;
	}

	/**
	 * The type the rest of the analysis gives narrowed to the classes, an area's carrier keeping its shape.
	 *
	 * @return Type|null null when that narrows nothing
	 */
	private function narrowed(Type $base, Type $tree, bool $widen): ?Type
	{
		if ($base instanceof ErrorType || $base instanceof NeverType) {
			return null;
		}

		$plain = self::plain($base);
		if ($tree->isSuperTypeOf($plain)->yes()) {
			return $widen ? self::widened($base, $plain, $tree) : null;
		}

		if ($plain->isSuperTypeOf($tree)->yes()) {
			$types = [];
			foreach ($tree instanceof UnionType ? $tree->getTypes() : [$tree] as $member) {
				$classes = $member->getObjectClassNames();
				$types[] = count($classes) === 1 ? $this->carrier($base, $classes[0]) ?? $member : $member;
			}

			return TypeCombinator::union(...$types);
		}

		$common = TypeCombinator::intersect($base, $tree);

		return $common instanceof NeverType ? null : $common;
	}

	/**
	 * The type joined with each class the tree proves that relates to none of its classes: a component the read may
	 * give, as a Forms shape answers only the forms a factory returns.
	 */
	private static function widened(Type $base, Type $plain, Type $tree): ?Type
	{
		if (!$plain->isObject()->yes()) {
			return null;
		}

		$others = [];
		foreach ($tree instanceof UnionType ? $tree->getTypes() : [$tree] as $member) {
			if ($member->isSuperTypeOf($plain)->no() && $plain->isSuperTypeOf($member)->no()) {
				$others[] = $member;
			}
		}

		return $others === [] ? null : TypeCombinator::union($base, ...$others);
	}

	/** Whether two types are of the same classes, compared without their nullability and carriers. */
	public static function sameClasses(Type $a, Type $b): bool
	{
		$a = self::plain(TypeCombinator::removeNull($a));
		$b = self::plain(TypeCombinator::removeNull($b));

		return $a->isSuperTypeOf($b)->yes() && $b->isSuperTypeOf($a)->yes();
	}

	/**
	 * The type by its classes alone: an area's carrier may answer for more than its class (a validated form is narrower
	 * than one not proven validated), which is no class the tree proves.
	 */
	private static function plain(Type $type): Type
	{
		$classes = $type->isObject()->yes() ? $type->getObjectClassNames() : [];
		if ($classes === []) {
			return $type;
		}

		$plain = [];
		foreach ($classes as $class) {
			$plain[] = new ObjectType($class);
		}

		return TypeCombinator::union(...$plain);
	}

	/** An area's carrier of the type narrowed to the class; of a union, the one member of the class carries it. */
	private function carrier(Type $base, string $class): ?Type
	{
		if ($base instanceof UnionType) {
			$of = [];
			foreach ($base->getTypes() as $member) {
				if (self::plain($member)->isSuperTypeOf(new ObjectType($class))->yes()) {
					$of[] = $member;
				}
			}

			if (count($of) !== 1) {
				return null;
			}

			$base = $of[0];
		}

		foreach ($this->narrowings as $narrowing) {
			$narrowed = $narrowing->narrowedTo($base, $class);
			if ($narrowed !== null) {
				return $narrowed;
			}
		}

		return null;
	}

}
