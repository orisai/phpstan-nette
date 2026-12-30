<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shape;

use OriPhpstan\Nette\Component\Shape\Certainty;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use function array_diff_key;
use function array_intersect_key;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function assert;
use function implode;
use function in_array;
use function ltrim;
use function usort;
use const SORT_REGULAR;

final class FormShape
{

	private ?string $className;

	/** @var array<int|string, ComponentSlot> */
	private array $slots;

	/** @var array<int|string, FormShape> */
	private array $containers;

	/** @var array<int|string, ReplicatorShape> */
	private array $replicators;

	private UnknownInfo $unknown;

	/** @var list<string> */
	private array $originNodeIds;

	/** @var array<int|string, string> */
	private array $containerPresence;

	/** @var array<int|string, string> */
	private array $replicatorPresence;

	/** @var array<int|string, string> */
	private array $componentTypes;

	/** @var array<int|string, string> */
	private array $componentTypePresence;

	/** @var non-empty-list<string|null> */
	private array $mappedTypes;

	/** @var array<int|string, true> */
	private array $outside;

	private ?Type $renderer;

	private ShapeOrigin $origin;

	/**
	 * @param array<int|string, ComponentSlot> $slots
	 * @param array<int|string, FormShape> $containers
	 * @param array<int|string, ReplicatorShape> $replicators
	 * @param list<string> $originNodeIds
	 * @param array<int|string, string> $containerPresence
	 * @param array<int|string, string> $replicatorPresence
	 * @param array<int|string, string> $componentTypes
	 * @param array<int|string, string> $componentTypePresence
	 * @param non-empty-list<string|null> $mappedTypes the classes the values may be mapped to, null for unmapped values
	 * @param array<int|string, true> $outside
	 * @param Type|null $renderer what getRenderer() of the form returns, null where the trace does not know it
	 */
	public function __construct(
		?string $className,
		array $slots,
		array $containers,
		array $replicators,
		UnknownInfo $unknown,
		array $originNodeIds,
		array $containerPresence = [],
		array $replicatorPresence = [],
		array $componentTypes = [],
		array $componentTypePresence = [],
		array $mappedTypes = [null],
		array $outside = [],
		?Type $renderer = null,
		?ShapeOrigin $origin = null
	)
	{
		// Producers spell the class with and without the leading backslash; consumers compare it verbatim.
		$this->className = $className === null ? null : ltrim($className, '\\');
		$this->slots = $slots;
		$this->containers = $containers;
		$this->replicators = $replicators;
		$this->unknown = $unknown;
		$this->originNodeIds = $originNodeIds;
		$this->containerPresence = $containerPresence;
		$this->replicatorPresence = $replicatorPresence;
		$this->componentTypes = $componentTypes;
		$this->componentTypePresence = $componentTypePresence;
		$this->mappedTypes = $mappedTypes;
		$this->outside = $outside;
		$this->renderer = $renderer;
		$this->origin = $origin ?? new ShapeOrigin();
	}

	public static function empty(?string $className = null): self
	{
		return new self($className, [], [], [], new UnknownInfo(), [], [], [], [], []);
	}

	public function getOrigin(): ShapeOrigin
	{
		return $this->origin;
	}

	/**
	 * Whether nothing is known of the form but its class: its origin was not resolved and no name is known.
	 */
	public function isUnknownForm(): bool
	{
		return $this->slots === []
			&& $this->containers === []
			&& $this->replicators === []
			&& $this->componentTypes === []
			&& in_array(UnknownReason::UNRESOLVED_ORIGIN, $this->unknown->getReasons(), true);
	}

	public function getClassName(): ?string
	{
		return $this->className;
	}

	/** @return array<int|string, ComponentSlot> */
	public function getSlots(): array
	{
		return $this->slots;
	}

	/** @return array<int|string, FormShape> */
	public function getContainers(): array
	{
		return $this->containers;
	}

	/** @return array<int|string, ReplicatorShape> */
	public function getReplicators(): array
	{
		return $this->replicators;
	}

	public function getUnknown(): UnknownInfo
	{
		return $this->unknown;
	}

	/** @return list<string> */
	public function getOriginNodeIds(): array
	{
		return $this->originNodeIds;
	}

	/** @return array<int|string, string> */
	public function getContainerPresence(): array
	{
		return $this->containerPresence;
	}

	/** @return array<int|string, string> */
	public function getReplicatorPresence(): array
	{
		return $this->replicatorPresence;
	}

	/** @return array<int|string, string> */
	public function getComponentTypes(): array
	{
		return $this->componentTypes;
	}

	/**
	 * The presence axis over componentTypes, keyed like it; read it through componentTypePresence() unless deriving
	 * a new shape.
	 *
	 * @return array<int|string, string>
	 */
	public function getComponentTypePresence(): array
	{
		return $this->componentTypePresence;
	}

	/**
	 * The presence of a componentTypes entry, MAYBE where none is recorded.
	 */
	public function componentTypePresence(string $name): string
	{
		return $this->componentTypePresence[$name] ?? Certainty::MAYBE;
	}

	/**
	 * The names only code outside the builder adds, by handing the form over or writing an element
	 * (`$this->fill($this['form'])`, `$this['form']['x'] = ...`).
	 *
	 * @return array<int|string, true>
	 */
	public function getOutsideNames(): array
	{
		return $this->outside;
	}

	public function isOutside(string $name): bool
	{
		return isset($this->outside[$name]);
	}

	/**
	 * The shape without the names only code outside the builder adds, open for that code: what the values of the form
	 * are known to hold.
	 */
	public function withoutOutsideNames(): self
	{
		$containers = [];
		foreach (array_diff_key($this->containers, $this->outside) as $name => $container) {
			$containers[$name] = $container->withoutOutsideNames();
		}

		if ($this->outside === [] && $containers === $this->containers) {
			return $this;
		}

		$shape = new self(
			$this->className,
			array_diff_key($this->slots, $this->outside),
			$containers,
			array_diff_key($this->replicators, $this->outside),
			$this->unknown,
			$this->originNodeIds,
			array_diff_key($this->containerPresence, $this->outside),
			array_diff_key($this->replicatorPresence, $this->outside),
			array_diff_key($this->componentTypes, $this->outside),
			array_diff_key($this->componentTypePresence, $this->outside),
			$this->mappedTypes,
			[],
			$this->renderer,
		);

		return $this->outside === [] ? $shape : $shape->withUnknownReason(UnknownReason::EXTERNAL_MUTATION_UNMODELLED);
	}

	/**
	 * The value classes this container may map into via $container->setMappedType(), for a replicator's inner shape
	 * those each row may be mapped to; null for the default ArrayHash/array crate of a path that maps to none.
	 *
	 * @return non-empty-list<string|null>
	 */
	public function getMappedTypes(): array
	{
		return $this->mappedTypes;
	}

	/**
	 * @param non-empty-list<string|null> $left
	 * @param non-empty-list<string|null> $right
	 * @return non-empty-list<string|null> each once, unmapped values last
	 */
	public static function joinMappedTypes(array $left, array $right): array
	{
		$types = array_values(array_unique([...$left, ...$right], SORT_REGULAR));
		usort(
			$types,
			static fn (?string $a, ?string $b): int => [$a === null, $a] <=> [$b === null, $b],
		);

		return $types;
	}

	/**
	 * @param array<int|string, ComponentSlot> $slots
	 * @param array<int|string, FormShape> $containers
	 */
	public function withSlotsAndContainers(array $slots, array $containers): self
	{
		$copy = clone $this;
		$copy->slots = $slots;
		$copy->containers = $containers;

		return $copy;
	}

	/**
	 * @param array<int|string, ComponentSlot> $slots
	 * @param array<int|string, FormShape> $containers
	 * @param array<int|string, ReplicatorShape> $replicators
	 */
	public function withComponents(array $slots, array $containers, array $replicators): self
	{
		$copy = $this->withSlotsAndContainers($slots, $containers);
		$copy->replicators = $replicators;

		return $copy;
	}

	public function withRenderer(?Type $renderer): self
	{
		$copy = clone $this;
		$copy->renderer = $renderer;

		return $copy;
	}

	/**
	 * @param list<int|string> $names of components the shape holds
	 */
	public function withPossiblyMissing(array $names): self
	{
		$copy = clone $this;
		foreach ($names as $name) {
			if (isset($copy->slots[$name])) {
				$copy->slots[$name] = $copy->slots[$name]->withPresence(
					Certainty::join($copy->slots[$name]->getPresence(), Certainty::MAYBE),
				);
			}

			if (isset($copy->containers[$name])) {
				$copy->containerPresence[$name] = Certainty::MAYBE;
			}

			if (isset($copy->replicators[$name])) {
				$copy->replicatorPresence[$name] = Certainty::MAYBE;
			}

			if (isset($copy->componentTypes[$name])) {
				$copy->componentTypePresence[$name] = Certainty::MAYBE;
			}
		}

		return $copy;
	}

	public function withContainer(string $name, self $container): self
	{
		$containers = $this->containers;
		$containers[$name] = $container;

		return new self(
			$this->className,
			$this->slots,
			$containers,
			$this->replicators,
			$this->unknown,
			$this->originNodeIds,
			$this->containerPresence,
			$this->replicatorPresence,
			$this->componentTypes,
			$this->componentTypePresence,
			$this->mappedTypes,
			$this->outside,
			$this->renderer,
			$this->origin,
		);
	}

	public function withReplicator(string $name, ReplicatorShape $replicator): self
	{
		$changed = clone $this;
		$changed->replicators[$name] = $replicator;

		return $changed;
	}

	public function withNameReason(string $reason): self
	{
		return new self(
			$this->className,
			$this->slots,
			$this->containers,
			$this->replicators,
			$this->unknown->withNameReason($reason),
			$this->originNodeIds,
			$this->containerPresence,
			$this->replicatorPresence,
			$this->componentTypes,
			$this->componentTypePresence,
			$this->mappedTypes,
			$this->outside,
			$this->renderer,
			$this->origin,
		);
	}

	public function withUnknownReason(string $reason): self
	{
		return new self(
			$this->className,
			$this->slots,
			$this->containers,
			$this->replicators,
			$this->unknown->withReason($reason),
			$this->originNodeIds,
			$this->containerPresence,
			$this->replicatorPresence,
			$this->componentTypes,
			$this->componentTypePresence,
			$this->mappedTypes,
			$this->outside,
			$this->renderer,
			$this->origin,
		);
	}

	/**
	 * This shape with what $later holds and it does not, each possibly there: the form a method is handed, with what
	 * may be added to it before the method returns. What this shape holds keeps its presence, flags and types, a
	 * container both hold is widened likewise, and the reasons $later is open for are added.
	 */
	public function withLaterAdds(self $later, bool $outside = false): self
	{
		$held = $this->slots + $this->containers + $this->replicators + $this->componentTypes;
		$added = new self(
			$this->className,
			array_diff_key($later->slots, $held),
			array_diff_key($later->containers, $held),
			array_diff_key($later->replicators, $held),
			new UnknownInfo(),
			[],
			array_diff_key($later->containerPresence, $held),
			array_diff_key($later->replicatorPresence, $held),
			array_diff_key($later->componentTypes, $held),
			array_diff_key($later->componentTypePresence, $held),
		);
		$added = $added->joinBranch(self::empty($this->className));
		$containers = $this->containers;
		foreach ($containers as $name => $container) {
			if (isset($later->containers[$name])) {
				$containers[$name] = $container->withLaterAdds($later->containers[$name], $outside);
			}
		}

		$replicators = $this->replicators;
		foreach ($replicators as $name => $replicator) {
			if (isset($later->replicators[$name])) {
				$inner = clone $later->replicators[$name]->getInner();
				// The rows held here are of the row factory already.
				$inner->unknown = $inner->unknown->withoutReason(UnknownReason::UNRESOLVED_ROW_FACTORY);
				$replicators[$name] = new ReplicatorShape(
					$replicator->getInner()->withLaterAdds($inner, $outside),
					$replicator->getOwn()->withLaterAdds($later->replicators[$name]->getOwn(), $outside),
				);
			}
		}

		$slots = $this->slots;
		foreach ($slots as $name => $slot) {
			if (isset($later->slots[$name])) {
				$slots[$name] = $slot->withItemsOf($later->slots[$name]);
			}
		}

		$marked = $this->outside;
		foreach ($added->slots + $added->containers + $added->replicators + $added->componentTypes as $name => $_) {
			if ($outside || isset($later->outside[$name])) {
				$marked[$name] = true;
			}
		}

		return new self(
			$this->className,
			$slots + $added->slots,
			$containers + $added->containers,
			$replicators + $added->replicators,
			$this->unknown->merge($later->unknown),
			$this->originNodeIds,
			$this->containerPresence + $added->containerPresence,
			$this->replicatorPresence + $added->replicatorPresence,
			$this->componentTypes + $added->componentTypes,
			$this->componentTypePresence + $added->componentTypePresence,
			$this->mappedTypes,
			$marked,
			self::joinRenderer($this->renderer, $later->renderer),
			$this->origin->joinedWith($later->origin->ofAddsOnly(), [], []),
		);
	}

	/**
	 * The shape where some of its components may have been removed.
	 *
	 * @param array<int|string, true>|null $names null for any of them
	 */
	public function withMaybeAbsent(?array $names): self
	{
		$held = $this->slots + $this->containers + $this->replicators + $this->componentTypes;
		$names ??= $held;
		if (array_intersect_key($held, $names) === []) {
			return $this;
		}

		$lacking = clone $this;
		foreach (array_intersect_key($this->slots, $names) as $name => $slot) {
			$lacking->slots[$name] = $slot->withPresence(Certainty::join($slot->getPresence(), Certainty::MAYBE));
		}

		$lacking->containerPresence = self::maybeAbsent($this->containers, $this->containerPresence, $names);
		$lacking->replicatorPresence = self::maybeAbsent($this->replicators, $this->replicatorPresence, $names);
		$lacking->componentTypePresence = self::maybeAbsent(
			$this->componentTypes,
			$this->componentTypePresence,
			$names,
		);

		return $lacking;
	}

	/**
	 * @param array<int|string, mixed> $held
	 * @param array<int|string, string> $presence
	 * @param array<int|string, mixed> $names
	 * @return array<int|string, string>
	 */
	private static function maybeAbsent(array $held, array $presence, array $names): array
	{
		foreach (array_intersect_key($held, $names) as $name => $_) {
			$presence[$name] = Certainty::join($presence[$name] ?? Certainty::HAPPENS, Certainty::MAYBE);
		}

		return $presence;
	}

	/**
	 * The join of two branches: a name present on only one side degrades to MAYBE.
	 */
	public function joinBranch(self $other): self
	{
		$slots = [];
		foreach (array_unique([...array_keys($this->slots), ...array_keys($other->slots)]) as $name) {
			$a = $this->slots[$name] ?? null;
			$b = $other->slots[$name] ?? null;
			if ($a !== null && $b !== null) {
				$slots[$name] = $a->mergeDuplicate($b);
			} else {
				$onlySide = $a ?? $b;
				assert($onlySide instanceof ComponentSlot);
				$slots[$name] = $onlySide->withPresence(Certainty::join($onlySide->getPresence(), Certainty::MAYBE));
			}
		}

		$containerNames = array_unique([...array_keys($this->containers), ...array_keys($other->containers)]);
		$containers = [];
		foreach ($containerNames as $name) {
			$a = $this->containers[$name] ?? null;
			$b = $other->containers[$name] ?? null;
			if ($a !== null && $b !== null) {
				$containers[$name] = $a->joinBranch($b);
			} else {
				$onlySide = $a ?? $b;
				assert($onlySide instanceof self);
				$containers[$name] = $onlySide;
			}
		}

		$replicatorNames = array_unique([...array_keys($this->replicators), ...array_keys($other->replicators)]);
		$replicators = [];
		foreach ($replicatorNames as $name) {
			$a = $this->replicators[$name] ?? null;
			$b = $other->replicators[$name] ?? null;
			if ($a !== null && $b !== null) {
				$replicators[$name] = new ReplicatorShape(
					$a->getInner()->joinBranch($b->getInner()),
					$a->getOwn()->joinBranch($b->getOwn()),
				);
			} else {
				$onlySide = $a ?? $b;
				assert($onlySide instanceof ReplicatorShape);
				$replicators[$name] = $onlySide;
			}
		}

		$containerPresence = self::joinPresence(
			$containerNames,
			$this->containerPresence,
			$other->containerPresence,
			$this->containers,
			$other->containers,
		);
		$replicatorPresence = self::joinPresence(
			$replicatorNames,
			$this->replicatorPresence,
			$other->replicatorPresence,
			$this->replicators,
			$other->replicators,
		);

		// The class names are a union, a name either side recorded keeps its class; their presence is a meet.
		$componentTypes = $this->componentTypes;
		foreach ($other->componentTypes as $name => $fqcn) {
			$componentTypes[$name] ??= $fqcn;
		}

		$componentTypePresence = self::joinPresence(
			array_keys($componentTypes),
			$this->componentTypePresence,
			$other->componentTypePresence,
			$this->componentTypes,
			$other->componentTypes,
			Certainty::MAYBE,
		);

		return new self(
			$this->joinClassName($other->className),
			$slots,
			$containers,
			$replicators,
			$this->unknown->merge($other->unknown),
			array_values(array_unique([...$this->originNodeIds, ...$other->originNodeIds])),
			$containerPresence,
			$replicatorPresence,
			$componentTypes,
			$componentTypePresence,
			self::joinMappedTypes($this->mappedTypes, $other->mappedTypes),
			$this->joinOutside($other),
			self::joinRenderer($this->renderer, $other->renderer),
			$this->origin->joinedWith(
				$other->origin,
				$this->slots + $this->containers + $this->replicators + $this->componentTypes,
				$other->slots + $other->containers + $other->replicators + $other->componentTypes,
			),
		);
	}

	/**
	 * What getRenderer() of the form returns: the renderer setRenderer() set on every path the trace followed, the
	 * default one where none was set; null where code the trace does not read may set another one.
	 */
	public function getRenderer(): ?Type
	{
		return $this->renderer !== null && $this->rendererFollowed() ? $this->renderer : null;
	}

	/**
	 * The renderer the trace recorded, whatever the reasons the shape is open for.
	 */
	public function getRecordedRenderer(): ?Type
	{
		return $this->renderer;
	}

	/**
	 * Whether every container of the form is open for nothing but names an add the trace read or a scope tag may give,
	 * so that no code the trace did not read may set a renderer.
	 */
	private function rendererFollowed(): bool
	{
		foreach ([...$this->unknown->getReasons(), ...$this->unknown->getNameReasons()] as $reason) {
			if ($reason !== UnknownReason::DYNAMIC_NAME && $reason !== UnknownReason::ALLOWED_OUTSIDE) {
				return false;
			}
		}

		foreach ($this->containers as $container) {
			if (!$container->rendererFollowed()) {
				return false;
			}
		}

		foreach ($this->replicators as $replicator) {
			if (!$replicator->getInner()->rendererFollowed() || !$replicator->getOwn()->rendererFollowed()) {
				return false;
			}
		}

		return true;
	}

	private static function joinRenderer(?Type $left, ?Type $right): ?Type
	{
		return $left === null || $right === null ? null : TypeCombinator::union($left, $right);
	}

	/**
	 * @return array<int|string, true> the names added only from outside: each side marks them or lacks them
	 */
	private function joinOutside(self $other): array
	{
		$outside = [];
		foreach ($this->outside + $other->outside as $name => $_) {
			if (
				(isset($this->outside[$name]) || !$this->holds((string) $name))
				&& (isset($other->outside[$name]) || !$other->holds((string) $name))
			) {
				$outside[$name] = true;
			}
		}

		return $outside;
	}

	/**
	 * This shape with only the names $other holds, a container's own children likewise, and open for nothing: a branch
	 * that may take away what $other holds but adds no name to it (a subclass read strictly).
	 */
	public function restrictedTo(self $other): self
	{
		$containers = [];
		foreach (array_intersect_key($this->containers, $other->containers) as $name => $container) {
			$containers[$name] = $container->restrictedTo($other->containers[$name]);
		}

		$held = $other->slots + $other->containers + $other->replicators + $other->componentTypes;

		return new self(
			$this->className,
			array_intersect_key($this->slots, $held),
			$containers + array_intersect_key($this->containers, $held),
			array_intersect_key($this->replicators, $held),
			new UnknownInfo(),
			$this->originNodeIds,
			array_intersect_key($this->containerPresence, $held),
			array_intersect_key($this->replicatorPresence, $held),
			array_intersect_key($this->componentTypes, $held),
			array_intersect_key($this->componentTypePresence, $held),
			$this->mappedTypes,
			array_intersect_key($this->outside, $held),
			$this->renderer,
			$this->origin,
		);
	}

	private function holds(string $name): bool
	{
		return isset($this->slots[$name])
			|| isset($this->containers[$name])
			|| isset($this->replicators[$name])
			|| isset($this->componentTypes[$name]);
	}

	/**
	 * The class of two branches: the deepest common class of unrelated ones (the component tree narrows it to the
	 * classes the branches create), the wider of related ones.
	 */
	private function joinClassName(?string $other): ?string
	{
		if ($this->className === null || $other === null) {
			return $this->mergeClassName($other);
		}

		$thisClass = (new ObjectType(ltrim($this->className, '\\')))->getClassReflection();
		$thatClass = (new ObjectType(ltrim($other, '\\')))->getClassReflection();
		if ($thisClass === null || $thatClass === null || $thisClass->getName() === $thatClass->getName()) {
			return $this->mergeClassName($other);
		}

		if ($thisClass->isSubclassOfClass($thatClass)) {
			return $thatClass->getName();
		}

		if ($thatClass->isSubclassOfClass($thisClass)) {
			return $thisClass->getName();
		}

		foreach ($thisClass->getParents() as $parent) {
			if ($thatClass->isSubclassOfClass($parent)) {
				return $parent->getName();
			}
		}

		return $this->mergeClassName($other);
	}

	private function mergeClassName(?string $other): ?string
	{
		if ($this->className === null) {
			return $other;
		}

		if ($other === null) {
			return $this->className;
		}

		$thisType = new ObjectType(ltrim($this->className, '\\'));
		$otherType = new ObjectType(ltrim($other, '\\'));

		if ($thisType->isSuperTypeOf($otherType)->yes()) {
			return $other;
		}

		return $this->className;
	}

	/**
	 * @param array<int|string> $names
	 * @param array<int|string, string> $presenceA
	 * @param array<int|string, string> $presenceB
	 * @param array<int|string, mixed> $childrenA
	 * @param array<int|string, mixed> $childrenB
	 * @param string $unrecorded the presence of a child one side holds with no presence entry of its own
	 * @return array<int|string, string>
	 */
	private static function joinPresence(
		array $names,
		array $presenceA,
		array $presenceB,
		array $childrenA,
		array $childrenB,
		string $unrecorded = Certainty::HAPPENS
	): array
	{
		$result = [];
		foreach ($names as $name) {
			$a = $presenceA[$name] ?? (isset($childrenA[$name]) ? $unrecorded : null);
			$b = $presenceB[$name] ?? (isset($childrenB[$name]) ? $unrecorded : null);
			if ($a === null && $b === null) {
				continue;
			}

			$result[$name] = $a === null
				? Certainty::join($b, Certainty::MAYBE)
				: ($b === null ? Certainty::join($a, Certainty::MAYBE) : Certainty::join($a, $b));
		}

		return $result;
	}

	public function describe(VerbosityLevel $level, bool $withValidated = false): string
	{
		$parts = [];

		foreach ($this->slots as $name => $slot) {
			$presence = $slot->getPresence();
			$optionalMarker = $presence === Certainty::MAYBE ? '?' : '';
			$value = $slot->isTypeOpaque() ? '*UNKNOWN*' : $slot->getValueType()->describe($level);
			if (!$slot->isTypeOpaque() && $slot->getUnvalidatedExtra() !== null && $withValidated) {
				$value .= '+validated(' . $slot->getValidatedValueType()->describe($level) . ')';
			}

			if (isset($this->containers[$name])) {
				$child = $this->containers[$name];
				$value = $child->getClassName() . $child->describe($level, $withValidated) . '|' . $value;
			}

			$parts[] = $name . $optionalMarker . ': ' . $value;
		}

		foreach ($this->containers as $name => $child) {
			if (isset($this->slots[$name])) {
				continue;
			}

			$optionalMarker = ($this->containerPresence[$name] ?? Certainty::HAPPENS) === Certainty::MAYBE ? '?' : '';
			$parts[] = $name . $optionalMarker . ': ' . $child->getClassName() . $child->describe(
				$level,
				$withValidated,
			);
		}

		foreach ($this->replicators as $name => $rep) {
			$optionalMarker = ($this->replicatorPresence[$name] ?? Certainty::HAPPENS) === Certainty::MAYBE ? '?' : '';
			$repInner = $rep->getInner();
			$repOwn = $rep->getOwn();
			// Shapes differing only in a replicator's own children must describe differently: equals() and union
			// dedup compare descriptions.
			$ownSuffix = self::isTrivialOwn($repOwn)
				? ''
				: '+own' . $repOwn->getClassName() . $repOwn->describe($level, $withValidated);
			$parts[] = $name . $optionalMarker . ': array<int|string, ' . $repInner->getClassName() . $repInner->describe(
				$level,
				$withValidated,
			) . '>' . $ownSuffix;
		}

		$body = implode(', ', $parts);
		if ($level === VerbosityLevel::cache() && $this->renderer !== null) {
			$body .= ($body === '' ? '' : ', ') . '…+renderer(' . $this->renderer->describe($level) . ')';
		}

		if ($level === VerbosityLevel::cache() && $this->mappedTypes !== [null]) {
			$body .= ($body === '' ? '' : ', ') . '…+mapped(' . implode('|', array_map(
				static fn (?string $class): string => $class ?? '',
				$this->mappedTypes,
			)) . ')';
		}

		if ($this->unknown->hasUnknown()) {
			$suffix = '…+unknown(' . implode(',', $this->unknown->getReasons()) . ')';
			$body = $body === '' ? $suffix : $body . ', ' . $suffix;
		}

		return '{' . $body . '}';
	}

	private static function isTrivialOwn(self $own): bool
	{
		return $own->slots === []
			&& $own->containers === []
			&& $own->replicators === []
			&& $own->componentTypes === []
			&& !$own->unknown->hasUnknown();
	}

}
