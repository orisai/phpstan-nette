<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shape;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Type;
use function array_key_exists;
use function array_slice;
use function count;
use function preg_match;

/**
 * What a Nette component-name path (`$form['a-b']`, `$form['a']['b']`, `getComponent('a-b')`) means over a form shape,
 * as Container::getComponent() resolves it.
 */
final class ShapePath
{

	/** A replicator row key: a replicator names each row by its integer index. */
	private const ROW_KEY_PATTERN = '~^\d++$~';

	/**
	 * A purely decimal segment, under a replicator a dynamically created row.
	 */
	public static function isRowKey(string $segment): bool
	{
		return preg_match(self::ROW_KEY_PATTERN, $segment) === 1;
	}

	/**
	 * Whether an offset with no constant value is a row key (an integer or a decimal-int-string); an offset with
	 * a constant value is decided by isRowKey(), which differs for names like '-1' and '007'.
	 */
	public static function isRowKeyType(Type $offsetType): TrinaryLogic
	{
		return $offsetType->isInteger()->or($offsetType->isDecimalIntegerString());
	}

	/** Any channel at all, including the opaque componentTypes one. */
	public static function hasChild(FormShape $shape, string $name): bool
	{
		return self::hasShapedChild($shape, $name)
			|| array_key_exists($name, $shape->getComponentTypes());
	}

	/**
	 * Any of the three channels that carry a shape of their own (not componentTypes, which carries only a class name).
	 */
	public static function hasShapedChild(FormShape $shape, string $name): bool
	{
		return array_key_exists($name, $shape->getSlots())
			|| array_key_exists($name, $shape->getContainers())
			|| array_key_exists($name, $shape->getReplicators());
	}

	/**
	 * Whether a channel holds the name with Certainty::HAPPENS presence; a shaped channel holding it answers
	 * before componentTypes.
	 */
	public static function hasDefiniteChild(FormShape $shape, string $name): bool
	{
		$slots = $shape->getSlots();
		if (isset($slots[$name])) {
			return $slots[$name]->getPresence() === Certainty::HAPPENS;
		}

		$containers = $shape->getContainers();
		if (isset($containers[$name])) {
			return ($shape->getContainerPresence()[$name] ?? Certainty::HAPPENS) === Certainty::HAPPENS;
		}

		$replicators = $shape->getReplicators();
		if (isset($replicators[$name])) {
			return ($shape->getReplicatorPresence()[$name] ?? Certainty::HAPPENS) === Certainty::HAPPENS;
		}

		return array_key_exists($name, $shape->getComponentTypes())
			&& $shape->componentTypePresence($name) === Certainty::HAPPENS;
	}

	/**
	 * The recorded presence of a child in the channel answering for it, null for a name the shape does not hold.
	 */
	public static function heldPresence(FormShape $shape, string $name): ?string
	{
		if (isset($shape->getSlots()[$name])) {
			return $shape->getSlots()[$name]->getPresence();
		}

		if (isset($shape->getContainers()[$name])) {
			return $shape->getContainerPresence()[$name] ?? Certainty::HAPPENS;
		}

		if (isset($shape->getReplicators()[$name])) {
			return $shape->getReplicatorPresence()[$name] ?? Certainty::HAPPENS;
		}

		return isset($shape->getComponentTypes()[$name]) ? $shape->componentTypePresence($name) : null;
	}

	/**
	 * The presence of one child: HAPPENS as hasDefiniteChild(), NEVER for a closed shape holding the name in no
	 * channel, MAYBE otherwise.
	 */
	public static function childPresence(FormShape $shape, string $name): string
	{
		if (self::hasDefiniteChild($shape, $name)) {
			return Certainty::HAPPENS;
		}

		return !$shape->getUnknown()->hasUnknown() && !self::hasChild($shape, $name)
			? Certainty::NEVER
			: Certainty::MAYBE;
	}

	/**
	 * hasDefiniteChild() over a whole path: every hop must be a definitely-attached container (or a
	 * definitely-attached replicator holding the leaf as an own child), and the leaf must be
	 * definitely present in whatever the walk landed in.
	 *
	 * @param non-empty-list<string> $segments
	 */
	public static function hasDefinitePath(FormShape $shape, array $segments): bool
	{
		$walk = self::walk($shape, $segments, true);

		$hop = $walk->getReplicatorHop();
		if ($hop !== null) {
			return self::replicatorHasDefinitePath($hop[0]->getOwn(), $hop[1]);
		}

		return $walk->isLeaf() && self::hasDefiniteChild($walk->getShape(), $walk->getSegment());
	}

	/**
	 * Whether the segment names a row: a decimal name, or a name the own children lack. A row may exist.
	 */
	public static function isRowSegment(FormShape $own, string $segment): bool
	{
		return self::isRowKey($segment) || (ComponentPath::isValidSegment($segment) && !self::hasChild($own, $segment));
	}

	/**
	 * Whether the segment certainly names a row: a name the own children lack only where the own children are closed.
	 */
	public static function isCertainRowSegment(FormShape $own, string $segment): bool
	{
		return self::isRowKey($segment)
			|| (
				self::isRowSegment($own, $segment)
				&& !$own->getUnknown()->hasUnknown()
				&& !$own->getUnknown()->hasNameUnknown()
			);
	}

	/**
	 * Whether the path is one of an own child: a row may not exist, nor what is below it.
	 *
	 * @param non-empty-list<string> $remainder
	 */
	public static function replicatorHasDefinitePath(FormShape $own, array $remainder): bool
	{
		return !self::isRowSegment($own, $remainder[0]) && self::hasDefinitePath($own, $remainder);
	}

	/**
	 * Descends every segment but the last and reports where it stopped.
	 *
	 * @param non-empty-list<string> $segments
	 * @param bool $requireDefinitePresence stop at a hop that may not be attached (for a question of definite
	 *     existence, not of a type or absence)
	 */
	public static function walk(
		FormShape $shape,
		array $segments,
		bool $requireDefinitePresence = false
	): ComponentPathWalk
	{
		$count = count($segments);

		// Validated before the walk: getComponent() throws for an invalid segment of a path whatever the container holds.
		if ($count > 1) {
			foreach ($segments as $segment) {
				if (!ComponentPath::isValidSegment($segment)) {
					return ComponentPathWalk::stopped(
						ComponentPathWalk::OUTCOME_INVALID_NAME,
						$shape,
						$segment,
					);
				}
			}
		}

		$current = $shape;
		for ($i = 0; $i < $count - 1; $i++) {
			$segment = $segments[$i];

			$replicators = $current->getReplicators();
			if (isset($replicators[$segment])) {
				if (
					$requireDefinitePresence
					&& ($current->getReplicatorPresence()[$segment] ?? Certainty::HAPPENS) !== Certainty::HAPPENS
				) {
					return ComponentPathWalk::stopped(
						ComponentPathWalk::OUTCOME_MAYBE_PRESENT,
						$current,
						$segment,
					);
				}

				return ComponentPathWalk::replicator(
					$current,
					$segment,
					$replicators[$segment],
					array_slice($segments, $i + 1),
				);
			}

			$containers = $current->getContainers();
			if (!isset($containers[$segment])) {
				return ComponentPathWalk::stopped(
					self::hasChild($current, $segment)
						? ComponentPathWalk::OUTCOME_NOT_CONTAINER
						: ComponentPathWalk::OUTCOME_MISSING,
					$current,
					$segment,
				);
			}

			if (
				$requireDefinitePresence
				&& ($current->getContainerPresence()[$segment] ?? Certainty::HAPPENS) !== Certainty::HAPPENS
			) {
				return ComponentPathWalk::stopped(
					ComponentPathWalk::OUTCOME_MAYBE_PRESENT,
					$current,
					$segment,
				);
			}

			$current = $containers[$segment];
		}

		return ComponentPathWalk::leaf($current, $segments[$count - 1]);
	}

}
