<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shapes;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Shape\ComponentSlot;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\UnknownInfo;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use function array_diff;
use function array_intersect;
use function array_intersect_key;
use function array_keys;
use function count;
use function sort;

/**
 * Which of two answers for the same form a read takes (docs/internals/forms.md#which-answer-a-read-takes): the traced
 * shape when it is more precise than the indexed one - its class the same or a subclass, every name the indexed shape
 * has, with a presence at least as certain, each value type a subtype, the same required, nullable, omission and
 * validation-scope flags (an omission the indexed shape cannot read excepted), its unknown reasons no more and among the
 * indexed ones (or, both open, no more of them), the mapped type kept and the indexed shape open for nothing the trace
 * does not read (a property write) - the indexed one when it
 * is not or when the two are equal, and where the two contradict each other (a name one certainly holds the other
 * certainly does not, classes neither of which extends the other) neither: their join, opened, so every name either
 * may hold is possibly there.
 */
final class ShapePrecision
{

	public const EQUAL = 'equal';

	public const TRACED = 'traced';

	public const INDEXED = 'indexed';

	public const CONTRADICTS = 'contradicts';

	// What the indexed shape opens for that the trace does not read: a write to a property holding the form.
	private const UNTRACED_REASONS = [
		UnknownReason::PROPERTY_WRITE_UNMODELLED,
	];

	private ReflectionProvider $reflectionProvider;

	public function __construct(ReflectionProvider $reflectionProvider)
	{
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * @return self::EQUAL|self::TRACED|self::INDEXED|self::CONTRADICTS
	 */
	public function compare(FormShape $traced, FormShape $indexed): string
	{
		$forward = $this->atLeastAsPrecise($traced, $indexed);
		if ($forward === null) {
			return self::CONTRADICTS;
		}

		if (!$forward) {
			return self::INDEXED;
		}

		return $this->atLeastAsPrecise($indexed, $traced) === true ? self::EQUAL : self::TRACED;
	}

	public function select(FormShape $indexed, ?FormShape $traced): FormShape
	{
		if ($traced === null) {
			return $indexed;
		}

		$compared = $this->compare($traced, $indexed);
		if ($compared === self::CONTRADICTS) {
			return $indexed->joinBranch($traced)->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN);
		}

		return $compared === self::TRACED ? $traced : $this->withPossiblyAdded($indexed, $traced);
	}

	// A name the trace says may be there - an add it read, on some paths or by a callback that may run - is possibly
	// there although the closed indexed shape claims it absent: a certain finding is never wrong (coordinator's default
	// of 2026-11-27, design-rulings.md). The indexed answer keeps everything else.
	public function withPossiblyAdded(FormShape $indexed, ?FormShape $traced): FormShape
	{
		if ($traced === null || $indexed->getUnknown()->hasUnknown()) {
			return $indexed;
		}

		$held = self::names($indexed);
		$added = [];
		foreach (self::names($traced) as $name => $presence) {
			if ($presence === Certainty::MAYBE && !isset($held[$name])) {
				$added[$name] = true;
			}
		}

		if ($added === []) {
			return $indexed;
		}

		$types = array_intersect_key($traced->getComponentTypes(), $added);

		return $indexed->withLaterAdds(new FormShape(
			$traced->getClassName(),
			array_intersect_key($traced->getSlots(), $added),
			array_intersect_key($traced->getContainers(), $added),
			array_intersect_key($traced->getReplicators(), $added),
			new UnknownInfo(),
			[],
			array_intersect_key($traced->getContainerPresence(), $added),
			array_intersect_key($traced->getReplicatorPresence(), $added),
			$types,
			array_intersect_key($traced->getComponentTypePresence(), $types),
			null,
			array_intersect_key($traced->getOutsideNames(), $added),
		));
	}

	// Null where the two contradict each other.
	private function atLeastAsPrecise(FormShape $a, FormShape $b): ?bool
	{
		// The class of an open shape may be a guess (the declared class of a row factory neither reads), so only two closed
		// shapes contradict by class.
		$class = $this->classPrecision($a->getClassName(), $b->getClassName());
		if ($class === null && ($a->getUnknown()->hasUnknown() || $b->getUnknown()->hasUnknown())) {
			return false;
		}

		if ($class !== true) {
			return $class;
		}

		$names = self::names($a);
		$other = self::names($b);
		$aClosed = !$a->getUnknown()->hasUnknown();
		$bClosed = !$b->getUnknown()->hasUnknown();
		$precise = true;
		foreach ($other + $names as $name => $_) {
			$left = $names[$name] ?? ($aClosed ? Certainty::NEVER : Certainty::UNKNOWN);
			$right = $other[$name] ?? ($bClosed ? Certainty::NEVER : Certainty::UNKNOWN);
			if (self::certain($left) && self::certain($right) && $left !== $right) {
				return null;
			}

			if (self::certain($right) && !self::certain($left)) {
				$precise = false;
			}

			if (isset($other[$name]) && $other[$name] !== Certainty::NEVER && !isset($names[$name])) {
				$precise = false;
			}
		}

		if (array_intersect($b->getUnknown()->getReasons(), self::UNTRACED_REASONS) !== []) {
			$precise = false;
		}

		foreach ($b->getSlots() as $name => $slot) {
			$mine = $a->getSlots()[$name] ?? null;
			if ($mine !== null && !self::typesWithin($mine, $slot)) {
				$precise = false;
			}
		}

		foreach ($b->getComponentTypes() as $name => $class) {
			$mine = $a->getComponentTypes()[$name] ?? null;
			$slot = $a->getSlots()[$name] ?? null;
			if (
				($mine !== null && $this->classPrecision($mine, $class) !== true)
				|| ($mine === null && $slot !== null && $this->classPrecision(
					$slot->getControlClass(),
					$class,
				) !== true)
			) {
				$precise = false;
			}
		}

		foreach ($b->getContainers() as $name => $container) {
			$mine = $a->getContainers()[$name] ?? null;
			if ($mine === null) {
				continue;
			}

			$inner = $this->atLeastAsPrecise($mine, $container);
			if ($inner === null) {
				return null;
			}

			$precise = $precise && $inner;
		}

		foreach ($b->getReplicators() as $name => $replicator) {
			$mine = $a->getReplicators()[$name] ?? null;
			if ($mine === null) {
				continue;
			}

			foreach ([[$mine->getInner(), $replicator->getInner()], [$mine->getOwn(), $replicator->getOwn()]] as [$x, $y]) {
				$inner = $this->atLeastAsPrecise($x, $y);
				if ($inner === null) {
					return null;
				}

				$precise = $precise && $inner;
			}
		}

		if ($b->getMappedType() !== null && $a->getMappedType() !== $b->getMappedType()) {
			$precise = false;
		}

		return $precise && self::reasonsWithin($a, $b);
	}

	// Whether the first class is the second or extends it.
	public function classAtLeastAsPrecise(?string $a, ?string $b): bool
	{
		return $this->classPrecision($a, $b) === true;
	}

	// True where the first class is the second or extends it, false where it is less known, null where neither extends
	// the other.
	private function classPrecision(?string $a, ?string $b): ?bool
	{
		if ($b === null || $a === $b) {
			return true;
		}

		if ($a === null) {
			return false;
		}

		if (!$this->reflectionProvider->hasClass($a) || !$this->reflectionProvider->hasClass($b)) {
			return false;
		}

		if ($this->reflectionProvider->getClass($a)->is($b)) {
			return true;
		}

		return $this->reflectionProvider->getClass($b)->is($a) ? false : null;
	}

	/**
	 * @return array<string, string>
	 */
	private static function names(FormShape $shape): array
	{
		$names = [];
		foreach ($shape->getComponentTypes() as $name => $_) {
			$names[$name] = $shape->componentTypePresence($name);
		}

		foreach ($shape->getSlots() as $name => $slot) {
			$names[$name] = $slot->getPresence();
		}

		foreach ($shape->getContainers() as $name => $_) {
			$names[$name] = $shape->getContainerPresence()[$name] ?? Certainty::HAPPENS;
		}

		foreach ($shape->getReplicators() as $name => $_) {
			$names[$name] = $shape->getReplicatorPresence()[$name] ?? Certainty::HAPPENS;
		}

		return $names;
	}

	private static function certain(string $presence): bool
	{
		return $presence === Certainty::HAPPENS || $presence === Certainty::NEVER;
	}

	// The flags the trace does not model all of (a disabler the old engine reads, the validation scopes of buttons the
	// old engine reads differently) are taken from the trace only where they agree; an omission the old engine cannot
	// read is no claim.
	private static function typesWithin(ComponentSlot $a, ComponentSlot $b): bool
	{
		$scopesA = array_keys($a->getScopedOutBy());
		$scopesB = array_keys($b->getScopedOutBy());
		sort($scopesA);
		sort($scopesB);

		return $a->isRequired() === $b->isRequired()
			&& $a->isNullable() === $b->isNullable()
			&& ($b->getOmission() === Certainty::UNKNOWN || $a->getOmission() === $b->getOmission())
			&& $scopesA === $scopesB
			&& $b->getValueType()->isSuperTypeOf($a->getValueType())->yes()
			&& $b->getValidatedValueType()->isSuperTypeOf($a->getValidatedValueType())->yes()
			&& ($b->getControlClass() === null || $a->getControlClass() === $b->getControlClass() || (
				$a->getControlClass() !== null
				&& (new ObjectType($b->getControlClass()))->isSuperTypeOf(new ObjectType($a->getControlClass()))->yes()
			));
	}

	private static function reasonsWithin(FormShape $a, FormShape $b): bool
	{
		foreach ([
			[$a->getUnknown()->getReasons(), $b->getUnknown()->getReasons()],
			[$a->getUnknown()->getNameReasons(), $b->getUnknown()->getNameReasons()],
		] as [$mine, $theirs]) {
			if ($mine === [] || array_diff($mine, $theirs) === []) {
				continue;
			}

			if ($theirs === [] || count($mine) > count($theirs)) {
				return false;
			}
		}

		return true;
	}

}
