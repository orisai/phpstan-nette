<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use Nette\Forms\Container;
use OriPhpstan\Nette\Component\Access\Action;
use OriPhpstan\Nette\Component\Access\Actor;
use OriPhpstan\Nette\Component\Access\ComponentScopes;
use OriPhpstan\Nette\Component\Access\ScopeLine;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Shape\ComponentSlot;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use OriPhpstan\Nette\Forms\Shape\UnknownInfo;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use function array_keys;
use function array_slice;
use function count;

/**
 * What the scope tags of a component's class say code outside it may do to a form of the component, applied to the
 * shape the code of the class gives.
 */
final class DeclaredOutside
{

	private ReflectionProvider $reflectionProvider;

	private ComponentScopes $scopes;

	private ControlAnnotationValueTypeReader $catalog;

	private FieldValues $values;

	public function __construct(
		ReflectionProvider $reflectionProvider,
		ComponentScopes $scopes,
		ControlAnnotationValueTypeReader $catalog,
		FieldValues $values
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->scopes = $scopes;
		$this->catalog = $catalog;
		$this->values = $values;
	}

	/**
	 * @param list<string> $path of the form in the component of the class
	 */
	public function applied(ClassReflection $class, array $path, FormShape $shape): FormShape
	{
		foreach ($this->scopes->linesOf($class) as $line) {
			$below = $line->getPath();
			if (
				array_slice($below, 0, count($path)) === array_slice($path, 0, count($below))
				&& self::changesShape($line)
			) {
				$shape = $this->at($shape, array_slice($below, count($path)), $line);
			}
		}

		return $shape;
	}

	/**
	 * Code of a subclass is the component's own and is read, whatever it is allowed.
	 */
	private static function changesShape(ScopeLine $line): bool
	{
		return $line->isFor(Actor::PARENT)
			&& ($line->allows(Action::ADD) || $line->allows(Action::REMOVE) || $line->allows(Action::CHANGE));
	}

	/**
	 * @param list<string> $path
	 */
	private function at(FormShape $shape, array $path, ScopeLine $line): FormShape
	{
		if ($path === []) {
			return $this->everywhere($shape, $line);
		}

		$name = $path[0];
		$rest = array_slice($path, 1);
		if ($rest === []) {
			$shape = $this->named($shape, $name, $line);
		}

		$containers = $shape->getContainers();
		$replicators = $shape->getReplicators();
		if (isset($containers[$name])) {
			$containers[$name] = $this->at($containers[$name], $rest, $line);
		}

		if (isset($replicators[$name])) {
			// The first name below a replicator is the one of a row.
			$replicators[$name] = new ReplicatorShape(
				$this->at($replicators[$name]->getInner(), array_slice($rest, 1), $line),
				$this->at($replicators[$name]->getOwn(), $rest, $line),
			);
		}

		return $shape->withComponents($shape->getSlots(), $containers, $replicators);
	}

	/**
	 * What the line allows with the component of the name itself.
	 */
	private function named(FormShape $shape, string $name, ScopeLine $line): FormShape
	{
		$held = $shape->getSlots() + $shape->getContainers() + $shape->getReplicators() + $shape->getComponentTypes();
		if (!isset($held[$name])) {
			return $line->allows(Action::ADD)
				? $shape->withLaterAdds(
					$this->added($name, $line->getClass())->withRenderer($shape->getRecordedRenderer()),
				)
				: $shape;
		}

		if ($line->allows(Action::REMOVE)) {
			$shape = $shape->withPossiblyMissing([$name]);
		}

		$slots = $shape->getSlots();
		if ($line->allows(Action::CHANGE) && isset($slots[$name])) {
			$slots[$name] = $this->changed($slots[$name]);
		}

		return $shape->withComponents($slots, $shape->getContainers(), $shape->getReplicators());
	}

	/**
	 * What the line allows with everything in the container.
	 */
	private function everywhere(FormShape $shape, ScopeLine $line): FormShape
	{
		if ($line->allows(Action::REMOVE)) {
			$shape = $shape->withPossiblyMissing(array_keys(
				$shape->getSlots() + $shape->getContainers() + $shape->getReplicators() + $shape->getComponentTypes(),
			));
		}

		$slots = $shape->getSlots();
		if ($line->allows(Action::CHANGE)) {
			foreach ($slots as $name => $slot) {
				$slots[$name] = $this->changed($slot);
			}
		}

		$containers = [];
		foreach ($shape->getContainers() as $name => $container) {
			$containers[$name] = $this->everywhere($container, $line);
		}

		$replicators = [];
		foreach ($shape->getReplicators() as $name => $replicator) {
			$replicators[$name] = new ReplicatorShape(
				$this->everywhere($replicator->getInner(), $line),
				$this->everywhere($replicator->getOwn(), $line),
			);
		}

		$shape = $shape->withComponents($slots, $containers, $replicators);

		return $line->allows(Action::ADD) ? $shape->withUnknownReason(UnknownReason::ALLOWED_OUTSIDE) : $shape;
	}

	private function added(string $name, ?string $class): FormShape
	{
		if ($class === null || !$this->reflectionProvider->hasClass($class)) {
			$unknown = new ComponentSlot($name, new MixedType(), Certainty::MAYBE, [], null, false, null, false, true);

			return new FormShape(null, [$name => $unknown], [], [], new UnknownInfo(), []);
		}

		if ($this->reflectionProvider->getClass($class)->is(Container::class)) {
			$open = FormShape::empty($class)->withUnknownReason(UnknownReason::ALLOWED_OUTSIDE);
			$presence = [$name => Certainty::MAYBE];

			return $this->catalog->replicatorMetaForContainerType(new ObjectType($class)) === null
				? new FormShape(null, [], [$name => $open], [], new UnknownInfo(), [], $presence)
				: new FormShape(
					null,
					[],
					[],
					[$name => new ReplicatorShape(
						FormShape::empty()->withUnknownReason(UnknownReason::ALLOWED_OUTSIDE),
						$open,
					)],
					new UnknownInfo(),
					[],
					[],
					$presence,
					[$name => $class],
					$presence,
				);
		}

		$resolution = $this->values->resolution($class, self::anyState());
		$slot = FormShapeProjection::slot($name, $resolution, Certainty::MAYBE);

		return new FormShape(
			null,
			$slot === null ? [] : [$name => $slot],
			[],
			[],
			new UnknownInfo(),
			[],
			[],
			[],
			[$name => $resolution->getControlClass() ?? $class],
			[$name => Certainty::MAYBE],
		);
	}

	/**
	 * The control in any state its class may be in.
	 */
	private function changed(ComponentSlot $slot): ComponentSlot
	{
		foreach ($slot->getControlClasses() ?? [] as $class) {
			$any = FormShapeProjection::slot(
				$slot->getName(),
				$this->values->resolution($class, self::anyState()),
				Certainty::HAPPENS,
			);
			$slot = $any === null ? $slot : $slot->mergeDuplicate($any->withPresence($slot->getPresence()));
		}

		return $slot;
	}

	private static function anyState(): FieldRecord
	{
		return FieldRecord::created(null, null, '')
			->withNullable(Certainty::UNKNOWN)
			->withDisabled(Certainty::UNKNOWN)
			->withOmitted(Certainty::UNKNOWN);
	}

}
