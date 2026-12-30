<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use Kdyby\Replicator\Container as KdybyReplicatorContainer;
use Nette\Forms\Container;
use Nette\Forms\Form;
use Nette\Forms\Rendering\DefaultFormRenderer;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Analyzer\HandlerEnds;
use OriPhpstan\Nette\Forms\Analyzer\ValidationScopes;
use OriPhpstan\Nette\Forms\Cache\TypeCanonicalizer;
use OriPhpstan\Nette\Forms\Catalog\ControlValueResolution;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Shape\ComponentSlot;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use OriPhpstan\Nette\Forms\Shape\ScopedSubmitter;
use OriPhpstan\Nette\Forms\Shape\ShapeOrigin;
use OriPhpstan\Nette\Forms\Shape\UnknownInfo;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTree;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Trace\Compose\ValueId;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function array_key_exists;
use function array_keys;
use function array_pop;
use function count;
use function in_array;
use function strpos;

/**
 * A traced form as the Forms shape (FormShape): the children the tree holds under the container's identity, each
 * control's value from its record, and why the tree may hold children the path does not name as unknown reasons.
 */
final class FormShapeProjection
{

	public const STORED_CALLBACK = 'a handler stored on an event the trace does not run may add a child later';

	public const EXTENSION_ADD = 'an add method the container does not declare may add other children';

	/** Where the stand-in for the rows of a replicator read under a name the trace does not know is allocated. */
	public const ANY_ROW = 'row of ';

	/** The name of a field removed under a name the trace does not know. */
	public const ANY_FIELD = '*';

	private const OPEN_REASONS = [
		self::EXTENSION_ADD => UnknownReason::EXTENSION_METHOD,
		self::STORED_CALLBACK => UnknownReason::CALLBACK_TIMING,
		ComponentTreeState::DYNAMIC_NAME => UnknownReason::DYNAMIC_NAME,
		ComponentTreeState::ESCAPED => UnknownReason::UNFOLLOWED_CALL,
		ComponentTreeState::NULLABLE => UnknownReason::UNFOLLOWED_CALL,
		ComponentTreeState::OVERRIDE => UnknownReason::UNFOLLOWED_CALL,
		ComponentTreeState::UNREAD_FACTORY => UnknownReason::UNFOLLOWED_CALL,
		ComponentTreeState::UNREAD_CREATOR => UnknownReason::UNRESOLVED_ORIGIN,
		ComponentTreeState::BUDGET => UnknownReason::TRACE_BUDGET,
	];

	private ReflectionProvider $reflectionProvider;

	private ControlAnnotationValueTypeReader $catalog;

	private FieldValues $values;

	private HandlerEnds $ends;

	private bool $spent;

	private AddConditions $adds;

	/** @var callable(string, string, string, string|null, string, string|null): (array{FormShape, list<ScopedSubmitter>}|null) */
	private $rows;

	/** @var list<ScopedSubmitter> */
	private array $rowSubmitters = [];

	/**
	 * @param callable(string, string, string, string|null, string, string|null): (array{FormShape, list<ScopedSubmitter>}|null) $rows the row shape of a
	 * replicator (its identity, the name it is held under by its parent, the parent, the replaced factory, its class, the
	 * row class it states) when its row factory is known, with the scoped buttons of the row
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		ControlAnnotationValueTypeReader $catalog,
		FieldValues $values,
		HandlerEnds $ends,
		callable $rows,
		bool $spent,
		AddConditions $adds
	)
	{
		$this->adds = $adds;
		$this->spent = $spent;
		$this->reflectionProvider = $reflectionProvider;
		$this->catalog = $catalog;
		$this->values = $values;
		$this->ends = $ends;
		$this->rows = $rows;
	}

	/**
	 * @param non-empty-array<string, true> $ids
	 */
	public function project(FormsTraceState $state, array $ids, string $entryClass): FormShape
	{
		$state = $this->opened($state);
		$shape = null;
		foreach ($ids as $id => $_) {
			$this->rowSubmitters = [];
			$one = $this->container($state, $id, $id === ValueId::ENTRY ? $entryClass : $this->classOf($id), 0);
			foreach ($this->submitters($state, $id, false) as [$submitter, $names]) {
				$one = ValidationScopes::outside($one, $names, $submitter);
			}

			$shape = $shape === null ? $one : $shape->joinBranch($one);
		}

		return TypeCanonicalizer::canonicalizeShape($shape);
	}

	/**
	 * @return array{FormShape, list<ScopedSubmitter>} a replicator's row with its scoped buttons, which scope the form
	 *     the row is in
	 */
	public function projectRow(FormsTraceState $state, string $id, string $class): array
	{
		$state = $this->opened($state);
		$this->rowSubmitters = [];
		$shape = $this->container($state, $id, $class, 0);
		$submitters = [];
		foreach ($this->submitters($state, $id, true) as [$submitter]) {
			$submitters[] = $submitter;
		}

		return [TypeCanonicalizer::canonicalizeShape($shape), $submitters];
	}

	/**
	 * The row of the replicators the ids are, as the parents holding them project it under the name they hold it at;
	 * null where one is no replicator or no parent holds it.
	 *
	 * @param non-empty-array<string, true> $ids
	 */
	public function rows(FormsTraceState $state, array $ids): ?FormShape
	{
		$replicators = [];
		foreach ($ids as $id => $_) {
			$class = $this->classOf($id);
			$replicator = $class === null
				? null
				: $this->catalog->replicatorMetaForContainerType(new ObjectType($class));
			if ($replicator === null) {
				return null;
			}

			$replicators[$id] = $replicator;
		}

		$state = $this->opened($state);
		$tree = $state->getComponentTree();
		$row = null;
		foreach ($replicators as $id => $replicator) {
			$holders = 0;
			foreach ($tree->parents() as $parent) {
				foreach ($tree->children($parent) as $key => [$presence, $held]) {
					if ($presence === Certainty::NEVER || !isset($held[$id])) {
						continue;
					}

					$holders++;
					$class = (string) $this->classOf($id);
					$stated = ReplicatorRowClass::ofReplicator($this->reflectionProvider, $class, $state->record($id));
					foreach (self::rowFactories($state->record($id)) as $replaced) {
						$one = (($this->rows)($id, (string) $key, $parent, $replaced, $class, $stated))[0]
							?? FormShape::empty($stated)->withUnknownReason(UnknownReason::UNRESOLVED_ROW_FACTORY);
						$row = $row === null ? $one : $row->joinBranch($one);
					}
				}
			}

			if ($holders === 0) {
				return null;
			}

			$row = $row === null ? null : $this->withAddsToRows($state, $id, $row, 0);
		}

		return $row === null ? null : TypeCanonicalizer::canonicalizeShape($row);
	}

	/**
	 * A trace that spent its budget holds every container open for it.
	 */
	private function opened(FormsTraceState $state): FormsTraceState
	{
		return $this->spent
			? $state->withComponentTree($state->getComponentTree()->withEveryOpened(ComponentTreeState::BUDGET))
			: $state;
	}

	/**
	 * @return list<array{ScopedSubmitter, list<string>}> each button below the container with a validation scope, the
	 *     buttons of the replicators' rows included, with the names of the container's children in its scope
	 */
	private function submitters(FormsTraceState $state, string $root, bool $nested): array
	{
		$tree = $state->getComponentTree();
		$names = [];
		foreach ($tree->children($root) as $key => [, $held]) {
			foreach ($held as $child => $_) {
				$names[$child] = (string) $key;
			}
		}

		$submitters = [];
		foreach ($this->rowSubmitters as $submitter) {
			$submitters[] = [$submitter, []];
		}

		$this->rowSubmitters = [];
		$buttons = [];
		$placed = [];
		$queue = [[$root, 0]];
		$seen = [];
		while ($queue !== []) {
			[$parent, $depth] = array_pop($queue);
			if (isset($seen[$parent]) || $depth > 8) {
				continue;
			}

			$seen[$parent] = true;
			foreach ($tree->children($parent) as $key => [$presence, $held]) {
				foreach ($held as $child => $_) {
					$placed[$child] = true;
					if ($tree->tracks($child)) {
						$queue[] = [$child, $depth + 1];
					} elseif ($presence !== Certainty::NEVER) {
						$buttons[$child] = (string) $key;
					}
				}
			}
		}

		// A button added under a name the trace does not know is held nowhere: it may be one of the container's.
		if (in_array(ComponentTreeState::DYNAMIC_NAME, $tree->openReasons($root), true)) {
			foreach ($tree->parents() as $parent) {
				foreach ($tree->children($parent) as [, $held]) {
					$placed += $held;
				}
			}

			foreach ($state->getRecords() as $id => $record) {
				if (!isset($placed[$id]) && !$tree->tracks($id) && $record->hasScope()) {
					$buttons[$id] = null;
				}
			}
		}

		foreach ($buttons as $child => $name) {
			$record = $state->record($child);
			if ($record === null || !$record->hasScope() || !ValueId::isAllocation($child)) {
				continue;
			}

			$scope = $record->getCertainScope();
			$inScope = [];
			foreach ($scope ?? [] as $id) {
				if ($nested || !isset($names[$id])) {
					$scope = null;

					break;
				}

				$inScope[] = $names[$id];
			}

			$submitters[] = [new ScopedSubmitter(
				$name,
				$record->getVariables(),
				ValueId::allocatedClass($child),
				$this->endsRequest($record),
				array_key_exists('addremoveonclick', $record->getCalls())
					|| array_key_exists('addcreateonclick', $record->getCalls()),
				$record->getScopeLine() ?? 0,
				$scope !== null && $record->isScopeEverywhere(),
			), $scope === null ? [] : $inScope];
		}

		return $submitters;
	}

	/**
	 * @return Certainty::*
	 */
	private function endsRequest(FieldRecord $record): string
	{
		$end = Certainty::NEVER;
		foreach ($record->getClicks() as [$handler, $lexicalClass]) {
			$owner = $this->reflectionProvider->hasClass($lexicalClass)
				? $this->reflectionProvider->getClass($lexicalClass)
				: null;
			$ends = $this->ends->ofHandlerOf($handler, $owner);
			if ($ends === Certainty::HAPPENS) {
				return Certainty::HAPPENS;
			}

			if ($ends === Certainty::MAYBE) {
				$end = Certainty::MAYBE;
			}
		}

		return $end;
	}

	/**
	 * The row factories a replicator may build its rows with: the one setFactory() last set on every path, otherwise the
	 * one it was created with joined with each one setFactory() set on some path.
	 *
	 * @return non-empty-list<string|null> null for the factory the replicator was created with
	 */
	private static function rowFactories(?FieldRecord $record): array
	{
		$calls = $record === null ? [] : $record->getCalls();
		if (array_key_exists('setfactory', $calls)) {
			return [$calls['setfactory']];
		}

		$some = $record === null ? [] : $record->getSomeCalls()['setfactory'] ?? [];

		return [null, ...$some];
	}

	/**
	 * @param array<string, true> $held
	 */
	private function kdybyRows(array $held): bool
	{
		foreach ($held as $child => $_) {
			if (!self::isRow($this->reflectionProvider, $child)) {
				return false;
			}
		}

		return $held !== [];
	}

	/**
	 * The row with what the code adds to one row beside the row factory, which another row may lack.
	 */
	private function withAddsToRows(FormsTraceState $state, string $replicator, FormShape $row, int $depth): FormShape
	{
		$tree = $state->getComponentTree();
		$class = ReplicatorRowClass::ofReplicator(
			$this->reflectionProvider,
			ValueId::allocatedClass($replicator),
			null,
		);
		$rows = [FormsTraceHooks::anyRow($replicator, $class ?? Container::class) => true];
		foreach ($tree->children($replicator) as [$presence, $held]) {
			if ($presence !== Certainty::NEVER && $this->kdybyRows($held)) {
				$rows += $held;
			}
		}

		foreach ($rows as $id => $_) {
			$row = self::withRemovals($state->getRemovals(), $id, $row);
		}

		foreach ($rows as $id => $_) {
			if ($tree->tracks($id)) {
				$row = self::openedBelow($tree, $id, $row)
					->withLaterAdds($this->container($state, $id, $row->getClassName(), $depth + 2, true));
			}
		}

		return $row;
	}

	/**
	 * The shape with the fields the code removes from the object, and from the containers below it, possibly absent.
	 *
	 * @param array<string, array<string, true>> $removals
	 */
	private static function withRemovals(array $removals, string $id, FormShape $shape): FormShape
	{
		if ($removals === []) {
			return $shape;
		}

		$names = $removals[$id] ?? [];
		$shape = $names === []
			? $shape
			: $shape->withMaybeAbsent(isset($names[self::ANY_FIELD]) ? null : $names);
		foreach ($shape->getContainers() as $name => $container) {
			$lacking = $container;
			foreach ([(string) $name, null] as $one) {
				$child = ComponentTree::childId($id, $one);
				$lacking = $child === null ? $lacking : self::withRemovals($removals, $child, $lacking);
			}

			$shape = $shape->withContainer((string) $name, $lacking);
		}

		foreach ($shape->getReplicators() as $name => $replicator) {
			$child = ComponentTree::childId($id, (string) $name);
			$rows = $child === null ? [] : self::childrenOnTheWay($removals, $child);
			if ($rows === []) {
				continue;
			}

			$row = $replicator->getInner();
			foreach ($rows as $nested) {
				$row = self::withRemovals($removals, $nested, $row);
			}

			$shape = $shape->withReplicator((string) $name, new ReplicatorShape($row, $replicator->getOwn()));
		}

		return $shape;
	}

	/**
	 * The children of the parent the objects are, or are below.
	 *
	 * @param array<string, mixed> $objects
	 * @return list<string>
	 */
	private static function childrenOnTheWay(array $objects, string $parent): array
	{
		$children = [];
		foreach ($objects as $id => $_) {
			while (($child = ComponentTree::childOf($id)) !== null) {
				if ($child[0] === $parent) {
					$children[$id] = true;
				}

				$id = $child[0];
			}
		}

		return array_keys($children);
	}

	/**
	 * The shape with the containers the code adds to below the object open.
	 */
	private static function openedBelow(ComponentTreeState $tree, string $id, FormShape $shape): FormShape
	{
		foreach ($shape->getContainers() as $name => $container) {
			$child = ComponentTree::childId($id, (string) $name);
			if ($child === null) {
				continue; // @codeCoverageIgnore a row is not nested as deep as childId() goes
			}

			$opened = self::openedBelow($tree, $child, $container);
			$opened = $tree->tracks($child) ? $opened->withUnknownReason(UnknownReason::UNFOLLOWED_CALL) : $opened;
			$shape = $opened === $container ? $shape : $shape->withContainer((string) $name, $opened);
		}

		return $shape;
	}

	public static function isAnyRow(string $id): bool
	{
		return strpos($id, '@' . self::ANY_ROW) !== false;
	}

	/**
	 * Whether the object is a row of a replicator: one Kdyby's own code creates, or the stand-in for any row.
	 */
	public static function isRow(ReflectionProvider $reflectionProvider, string $id): bool
	{
		if (!ValueId::isAllocation($id)) {
			return false;
		}

		if (self::isAnyRow($id)) {
			return true;
		}

		$file = $reflectionProvider->hasClass(KdybyReplicatorContainer::class)
			? $reflectionProvider->getClass(KdybyReplicatorContainer::class)->getFileName()
			: null;

		return $file !== null && strpos($id, '@' . $file . ':') !== false;
	}

	/**
	 * @param bool $replicatorOwn the own children of a replicator or what is added to one of its rows, which leave out the
	 *     rows Kdyby's own code created (a row read by a name its own children lack, a default row)
	 */
	private function container(
		FormsTraceState $state,
		string $id,
		?string $class,
		int $depth,
		bool $replicatorOwn = false
	): FormShape
	{
		$tree = $state->getComponentTree();
		if (!$tree->tracks($id)) {
			return FormShape::empty($class)->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN);
		}

		$unknown = new UnknownInfo();
		$row = $replicatorOwn && $this->catalog->replicatorMetaForContainerType(
			new ObjectType(ValueId::allocatedClass($id)),
		) === null;
		foreach ($tree->openReasons($id) as $reason) {
			// What the row factory adds to a row is its shape.
			if ($row && $reason === ComponentTreeState::UNREAD_CREATOR) {
				continue;
			}

			$mapped = self::OPEN_REASONS[$reason] ?? null;
			if ($mapped === UnknownReason::DYNAMIC_NAME) {
				$unknown = $unknown->withNameReason($mapped);
			}

			$unknown = $mapped === null ? $unknown : $unknown->withReason($mapped);
		}

		$slots = [];
		$containers = [];
		$replicators = [];
		$containerPresence = [];
		$replicatorPresence = [];
		$types = [];
		$typePresence = [];
		foreach ($tree->children($id) as $key => [$presence, $held]) {
			$name = (string) $key;
			if ($presence === Certainty::NEVER || ($replicatorOwn && $this->kdybyRows($held))) {
				continue;
			}

			// A name held as children of different kinds (a container on one path, a control on another) holds each
			// kind on some paths only.
			if ($presence === Certainty::UNKNOWN || ($presence === Certainty::HAPPENS && $this->kinds($held) > 1)) {
				$presence = Certainty::MAYBE;
			}

			foreach ($held === [] ? ['' => true] : $held as $child => $__) {
				$record = $child === '' ? null : $state->record($child);
				$childClass = $child === ''
					? null
					: ($record !== null ? $record->getTaggedClass() : null)
						?? $this->classOf($child)
						?? $this->declaredClassOf($record);
				if (
					$childClass !== null
					&& $this->reflectionProvider->getClass($childClass)->is(
						Container::class,
					)
				) {
					if ($depth >= 8) {
						$cut = FormShape::empty($childClass)->withUnknownReason(UnknownReason::TRACE_BUDGET);
						$containers[$name] = isset($containers[$name]) ? $containers[$name]->joinBranch($cut) : $cut;
						$containerPresence[$name] = $presence;

						continue;
					}

					$replicator = $this->catalog->replicatorMetaForContainerType(new ObjectType($childClass));
					$own = $this->container($state, $child, $childClass, $depth + 1, $replicator !== null);
					if ($replicator !== null) {
						$row = null;
						$stated = ReplicatorRowClass::ofReplicator($this->reflectionProvider, $childClass, $record);
						foreach (self::rowFactories($record) as $replaced) {
							$traced = ($this->rows)($child, $name, $id, $replaced, $childClass, $stated);
							foreach ($traced[1] ?? [] as $submitter) {
								$this->rowSubmitters[] = $submitter;
							}

							$one = $traced[0]
								?? FormShape::empty($stated)->withUnknownReason(UnknownReason::UNRESOLVED_ROW_FACTORY);
							$row = $row === null ? $one : $row->joinBranch($one);
						}

						$row = $this->withAddsToRows($state, $child, $row, $depth);
						$replicators[$name] = isset($replicators[$name])
							? new ReplicatorShape(
								$replicators[$name]->getInner()->joinBranch($row),
								$replicators[$name]->getOwn()->joinBranch($own),
							)
							: new ReplicatorShape($row, $own);
						$replicatorPresence[$name] = $presence;
						$types[$name] = $childClass;
						$typePresence[$name] = $presence;

						continue;
					}

					$containers[$name] = isset($containers[$name]) ? $containers[$name]->joinBranch($own) : $own;
					$containerPresence[$name] = $presence;

					continue;
				}

				$resolution = $childClass === null
					? new ControlValueResolution(ControlValueResolution::KIND_UNKNOWN_TYPE, null)
					: $this->values->resolution($childClass, $record);
				$slot = self::slot($name, $resolution, $presence);
				if ($resolution->getKind() === ControlValueResolution::KIND_OMITTED
					|| $resolution->getKind() === ControlValueResolution::KIND_UNKNOWN_TYPE) {
					if ($resolution->getControlClass() !== null) {
						$types[$name] = $resolution->getControlClass();
						$typePresence[$name] = $presence;
					}
				}

				if ($slot !== null) {
					$slots[$name] = isset($slots[$name]) ? $slots[$name]->mergeDuplicate($slot) : $slot;
				}
			}
		}

		$record = $state->record($id);

		return new FormShape(
			$class,
			$slots,
			$containers,
			$replicators,
			$unknown,
			[],
			$containerPresence,
			$replicatorPresence,
			$types,
			$typePresence,
			$record === null ? [null] : $record->getMappedTypes(),
			[],
			$this->renderer($tree->openReasons($id), $class, $record),
			$this->origin($id, $containerPresence + $replicatorPresence + $typePresence, $slots),
		);
	}

	/**
	 * @param array<int|string, string> $presence of the children contributing no value of a control
	 * @param array<int|string, ComponentSlot> $slots
	 */
	private function origin(string $id, array $presence, array $slots): ShapeOrigin
	{
		foreach ($slots as $name => $slot) {
			$presence[$name] ??= $slot->getPresence();
		}

		$names = [];
		foreach ($presence as $name => $certainty) {
			if ($certainty === Certainty::MAYBE) {
				$names[] = (string) $name;
			}
		}

		return $this->adds->originOf($id, $names);
	}

	/**
	 * What getRenderer() of a form returns, where nette/forms' getRenderer() and setRenderer() run and nothing but an
	 * add under a name the trace could not read opens the form.
	 *
	 * @param list<string> $openReasons
	 */
	private function renderer(array $openReasons, ?string $class, ?FieldRecord $record): ?Type
	{
		foreach ($openReasons as $reason) {
			if ($reason !== ComponentTreeState::DYNAMIC_NAME) {
				return null;
			}
		}

		if ($class === null || !$this->reflectionProvider->hasClass($class)) {
			return null;
		}

		$reflection = $this->reflectionProvider->getClass($class);
		if (!$reflection->is(Form::class)) {
			return null;
		}

		foreach (['getRenderer', 'setRenderer'] as $method) {
			if ($reflection->getNativeMethod($method)->getDeclaringClass()->getName() !== Form::class) {
				return null;
			}
		}

		return $record === null ? new ObjectType(DefaultFormRenderer::class) : $record->rendererType();
	}

	/**
	 * @param Certainty::* $presence
	 */
	public static function slot(string $name, ControlValueResolution $resolution, string $presence): ?ComponentSlot
	{
		if ($resolution->getKind() === ControlValueResolution::KIND_VALUE) {
			return new ComponentSlot(
				$name,
				$resolution->getValueType() ?? new MixedType(),
				$presence,
				[],
				$resolution->getControlClass(),
				$resolution->isNullable(),
				$resolution->getWriteSpec(),
				$resolution->isRequired(),
				false,
				$resolution->getOmission(),
				$resolution->getUnvalidatedExtra(),
			);
		}

		if ($resolution->getKind() !== ControlValueResolution::KIND_UNKNOWN_TYPE) {
			return null;
		}

		return new ComponentSlot(
			$name,
			$resolution->getValueType() ?? new MixedType(),
			$presence,
			[],
			null,
			$resolution->isNullable(),
			$resolution->getWriteSpec(),
			false,
			true,
			$resolution->getOmission(),
			$resolution->getUnvalidatedExtra(),
		);
	}

	/**
	 * @param array<string, true> $held
	 */
	private function kinds(array $held): int
	{
		$kinds = [];
		foreach ($held as $child => $_) {
			$class = $this->classOf($child);
			if ($class === null || !$this->reflectionProvider->getClass($class)->is(Container::class)) {
				$kinds['control'] = true;
			} elseif ($this->catalog->replicatorMetaForContainerType(new ObjectType($class)) !== null) {
				$kinds['replicator'] = true;
			} else {
				$kinds['container'] = true;
			}
		}

		return count($kinds);
	}

	private function declaredClassOf(?FieldRecord $record): ?string
	{
		$class = $record === null ? null : $record->getDeclaredClass();

		return $class !== null && $this->reflectionProvider->hasClass($class)
			? $this->reflectionProvider->getClass($class)->getName()
			: null;
	}

	private function classOf(string $id): ?string
	{
		if (!ValueId::isAllocation($id)) {
			return null;
		}

		$class = ValueId::allocatedClass($id);

		return $this->reflectionProvider->hasClass($class)
			? $this->reflectionProvider->getClass($class)->getName()
			: null;
	}

}
