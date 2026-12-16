<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Type;

use Nette\Forms\Container as NetteContainer;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use PHPStan\Type\ErrorType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_key_first;
use function count;
use function ltrim;

final class FormShapeProjector
{

	/**
	 * The type of a separator-joined path (`$form['filter']['rep-addNode']`) over the shape: the leaf by childType(),
	 * the rest past a replicator by FormReplicatorType::pathType().
	 *
	 * @param non-empty-list<string> $segments
	 * @return Type|null null where the walk stops before the leaf
	 */
	public static function offsetPath(FormShape $shape, array $segments): ?Type
	{
		$walk = ShapePath::walk($shape, $segments);

		$hop = $walk->getReplicatorHop();
		if ($hop !== null) {
			$replicator = self::replicatorType($walk->getShape(), $walk->getSegment(), $hop[0]);

			return $replicator === null ? null : $replicator->pathType($hop[1]);
		}

		if (!$walk->isLeaf()) {
			return null;
		}

		$leafShape = $walk->getShape();

		return self::childType($leafShape, $walk->getSegment()) ?? self::unknownLeaf($leafShape);
	}

	/**
	 * The type of a name any channel of the shape holds, componentTypes included, whatever its presence.
	 *
	 * @return Type|null null where no channel names the child, which is no absence verdict
	 */
	public static function childType(FormShape $shape, string $name): ?Type
	{
		if (ShapePath::hasShapedChild($shape, $name)) {
			return self::offset($shape, $name);
		}

		$componentTypes = $shape->getComponentTypes();

		return isset($componentTypes[$name]) ? new ObjectType($componentTypes[$name]) : null;
	}

	/**
	 * What a name the shape holds in no channel resolves to: mixed for an open shape, ErrorType for a closed one
	 * (FormShapeUnknownAccessRule reports the absence).
	 */
	private static function unknownLeaf(FormShape $shape): Type
	{
		return $shape->getUnknown()->hasUnknown() ? new MixedType() : new ErrorType();
	}

	/**
	 * The type of a name over the three shaped channels (not componentTypes), never widened with null: the slot and
	 * container channels unioned where both answer, the replicator channel after them.
	 */
	public static function offset(FormShape $shape, string $name): Type
	{
		$slotType = self::slotControlType($shape, $name);
		$containerType = self::containerChildType($shape, $name);
		if ($slotType !== null && $containerType !== null) {
			return TypeCombinator::union($containerType, $slotType);
		}

		if ($containerType !== null) {
			return $containerType;
		}

		if ($slotType !== null) {
			return $slotType;
		}

		$slots = $shape->getSlots();
		if (isset($slots[$name])) {
			return $slots[$name]->isTypeOpaque() ? self::classlessChild($shape, $name) : new MixedType();
		}

		$containers = $shape->getContainers();
		if (isset($containers[$name])) {
			return self::classlessChild($shape, $name);
		}

		$replicators = $shape->getReplicators();
		if (isset($replicators[$name])) {
			$replicator = $replicators[$name];

			$class = $shape->getComponentTypes()[$name] ?? null;

			return self::replicatorType($shape, $name, $replicator)
				?? ($class === null ? new MixedType() : new ReplicatorObjectType($class));
		}

		return self::unknownLeaf($shape);
	}

	/**
	 * The slot channel's type of a name, one FormControlType per control class unioned; null where the slot channel
	 * does not answer (no slot, an opaque one, one with no control class).
	 */
	private static function slotControlType(FormShape $shape, string $name): ?Type
	{
		$slots = $shape->getSlots();
		if (!isset($slots[$name]) || $slots[$name]->isTypeOpaque()) {
			return null;
		}

		$slot = $slots[$name];
		$classes = $slot->getControlClasses();
		if ($classes === null || $classes === []) {
			return null;
		}

		$arms = [];
		foreach ($classes as $class) {
			$arms[] = new FormControlType(
				$class,
				$slot->getValueType(),
				$slot->getAcceptedSetSpec(),
				$slot->isNullable(),
			);
		}

		return count($arms) === 1 ? $arms[0] : TypeCombinator::union(...$arms);
	}

	/**
	 * The container channel's type of a name: a FormShapeType over a usable shape, the bare class otherwise; null
	 * where the shape holds no container for it or one with no class.
	 */
	private static function containerChildType(FormShape $shape, string $name): ?Type
	{
		$containers = $shape->getContainers();
		if (!isset($containers[$name])) {
			return null;
		}

		$child = $containers[$name];
		$childClass = $child->getClassName();
		if ($childClass === null) {
			return null;
		}

		return self::isUsableInnerShape($child)
			? new FormShapeType($childClass, $child)
			: new ObjectType($childClass);
	}

	/**
	 * Whether a child shape can be wrapped in a FormShapeType/FormReplicatorType: it has a forms container class, and
	 * children or a closed shape (a closed empty shape is a proof, an open empty one is uninformative).
	 */
	public static function isUsableInnerShape(FormShape $inner): bool
	{
		$className = $inner->getClassName();
		if ($className === null) {
			return false;
		}

		if (!(new ObjectType(NetteContainer::class))->isSuperTypeOf(
			new ObjectType(ltrim($className, '\\')),
		)->yes()
		) {
			return false;
		}

		if ($inner->getContainers() !== []
			|| $inner->getSlots() !== []
			|| $inner->getReplicators() !== []
			|| $inner->getComponentTypes() !== []
		) {
			return true;
		}

		return !$inner->getUnknown()->hasUnknown();
	}

	/**
	 * The type of a name a channel holds but could not name a class for: the componentTypes class, mixed where that
	 * holds none.
	 */
	private static function classlessChild(FormShape $shape, string $name): Type
	{
		$componentTypes = $shape->getComponentTypes();

		return isset($componentTypes[$name]) ? new ObjectType($componentTypes[$name]) : new MixedType();
	}

	/**
	 * The FormReplicatorType over the replicator's own class (its componentTypes entry, the row class otherwise) and its
	 * row; null where either class is unknown.
	 */
	public static function replicatorType(
		FormShape $shape,
		string $name,
		ReplicatorShape $replicator
	): ?FormReplicatorType
	{
		$inner = $replicator->getInner();
		$rowClass = $inner->getClassName();
		$replicatorClass = $shape->getComponentTypes()[$name] ?? $rowClass;
		if ($replicatorClass === null || !self::isRowShape($inner)) {
			return null;
		}

		return new FormReplicatorType($replicatorClass, (string) $rowClass, $inner, $replicator->getOwn());
	}

	/**
	 * Whether a replicator's row shape can be the row of a FormReplicatorType: a usable shape, or the open row of a
	 * replicator whose row factory the trace could not resolve.
	 */
	public static function isRowShape(FormShape $inner): bool
	{
		if (self::isUsableInnerShape($inner)) {
			return true;
		}

		$className = $inner->getClassName();

		return $className !== null
			&& $inner->getUnknown()->hasUnknown()
			&& (new ObjectType(NetteContainer::class))->isSuperTypeOf(new ObjectType(ltrim($className, '\\')))->yes();
	}

	/**
	 * The class a replicator creates its rows of, as its createContainer() declares it; null where the replicator
	 * declares no such method or more than one class.
	 */
	public static function rowClassOf(string $replicatorClass): ?string
	{
		$reflection = (new ObjectType($replicatorClass))->getClassReflection();
		if ($reflection === null || !$reflection->hasNativeMethod('createContainer')) {
			return null;
		}

		$classes = [];
		foreach ($reflection->getNativeMethod('createContainer')->getVariants() as $variant) {
			foreach ($variant->getReturnType()->getObjectClassNames() as $class) {
				$classes[$class] = true;
			}
		}

		return count($classes) === 1 ? array_key_first($classes) : null;
	}

}
