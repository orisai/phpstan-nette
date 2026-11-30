<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use Kdyby\Replicator\Container as KdybyReplicatorContainer;
use Nette\Forms\Container;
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
use OriPhpstan\Nette\Forms\Shape\UnknownInfo;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Type\FormShapeProjector;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Trace\Compose\ValueId;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use function array_key_exists;
use function array_pop;
use function count;
use function in_array;
use function strpos;

/**
 * A traced form as the Forms shape (FormShape): the children the tree holds under the container's identity - their
 * names, presence and classes, a container nested, a replicator with its row (the row factory run with a row) and its
 * own children - and each control's value from its record (FieldValues). Why the tree may hold children the path
 * does not name becomes the shape's unknown reasons.
 */
final class FormShapeProjection
{

	public const STORED_CALLBACK = 'a handler stored on an event the trace does not run may add a child later';

	public const EXTENSION_ADD = 'an add method the container does not declare may add other children';

	private const OPEN_REASONS = [
		self::EXTENSION_ADD => UnknownReason::EXTENSION_METHOD,
		self::STORED_CALLBACK => UnknownReason::CALLBACK_TIMING,
		ComponentTreeState::DYNAMIC_NAME => UnknownReason::DYNAMIC_NAME,
		ComponentTreeState::ESCAPED => UnknownReason::UNFOLLOWED_CALL,
		ComponentTreeState::OVERRIDE => UnknownReason::UNFOLLOWED_CALL,
		ComponentTreeState::UNREAD_CREATOR => UnknownReason::UNRESOLVED_ORIGIN,
		ComponentTreeState::BUDGET => UnknownReason::TRACE_BUDGET,
	];

	private ReflectionProvider $reflectionProvider;

	private ControlAnnotationValueTypeReader $catalog;

	private FieldValues $values;

	private HandlerEnds $ends;

	private bool $spent;

	/** @var callable(string, string, string, string|null): (array{FormShape, list<ScopedSubmitter>}|null) */
	private $rows;

	/** @var list<ScopedSubmitter> */
	private array $rowSubmitters = [];

	/**
	 * @param callable(string, string, string, string|null): (array{FormShape, list<ScopedSubmitter>}|null) $rows the row shape of a
	 * replicator (its identity, the name it is held under by its parent, the parent) when its row factory is known,
	 * with the scoped buttons of the row
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		ControlAnnotationValueTypeReader $catalog,
		FieldValues $values,
		HandlerEnds $ends,
		callable $rows,
		bool $spent = false
	)
	{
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

	// A replicator's row, with its scoped buttons: they scope the form the row is in, a control of the row in a scope
	// being a scope the form's reading does not know.

	/**
	 * @return array{FormShape, list<ScopedSubmitter>}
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

	// The row of the replicators the ids are, as the parents holding them project it under the name they hold it at;
	// null where one is no replicator or no parent holds it.

	/**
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
					foreach (self::rowFactories($state->record($id)) as $replaced) {
						$one = (($this->rows)($id, (string) $key, $parent, $replaced))[0]
							?? FormShape::empty(FormShapeProjector::rowClassOf((string) $this->classOf($id)))
								->withUnknownReason(UnknownReason::UNRESOLVED_ROW_FACTORY);
						$row = $row === null ? $one : $row->joinBranch($one);
					}
				}
			}

			if ($holders === 0) {
				return null;
			}
		}

		return $row === null ? null : TypeCanonicalizer::canonicalizeShape($row);
	}

	// A trace that spent its budget holds every container open for it.
	private function opened(FormsTraceState $state): FormsTraceState
	{
		return $this->spent
			? $state->withComponentTree($state->getComponentTree()->withEveryOpened(ComponentTreeState::BUDGET))
			: $state;
	}

	// Each button below the container with a validation scope (ScopedSubmitter, as ValidationScopes builds it), with the
	// names of the container's children in its scope: its click handlers, whether they end the request (HandlerEnds) or
	// empty onSuccess (the replicator's buttons), and the buttons of the replicators' rows.

	/**
	 * @return list<array{ScopedSubmitter, list<string>}>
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

	// The row factories a replicator may build its rows with: the one setFactory() last set on every path, otherwise the
	// one it was created with joined with each one setFactory() set on some path (null stands for the created one).

	/**
	 * @return non-empty-list<string|null>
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
		if ($held === [] || !$this->reflectionProvider->hasClass(KdybyReplicatorContainer::class)) {
			return false;
		}

		$file = $this->reflectionProvider->getClass(KdybyReplicatorContainer::class)->getFileName();
		if ($file === null) {
			return false;
		}

		foreach ($held as $child => $_) {
			if (!ValueId::isAllocation($child) || strpos($child, '@' . $file . ':') === false) {
				return false;
			}
		}

		return true;
	}

	// The own children of a replicator leave out the rows Kdyby's own code created (a row read by a name its own children
	// lack, a default row): Kdyby's replicator code adds rows only (KdybyReplicatorModelTest), which the replicator's
	// row shape stands for.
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
		foreach ($tree->openReasons($id) as $reason) {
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
					&& $depth < 8
				) {
					$replicator = $this->catalog->replicatorMetaForContainerType(new ObjectType($childClass));
					$own = $this->container($state, $child, $childClass, $depth + 1, $replicator !== null);
					if ($replicator !== null) {
						$row = null;
						foreach (self::rowFactories($record) as $replaced) {
							$traced = ($this->rows)($child, $name, $id, $replaced);
							foreach ($traced[1] ?? [] as $submitter) {
								$this->rowSubmitters[] = $submitter;
							}

							$one = $traced[0]
								?? FormShape::empty(FormShapeProjector::rowClassOf($childClass))
									->withUnknownReason(UnknownReason::UNRESOLVED_ROW_FACTORY);
							$row = $row === null ? $one : $row->joinBranch($one);
						}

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
				$slot = $this->slot($name, $resolution, $presence);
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
			$record === null ? null : $record->getMappedType(),
		);
	}

	/**
	 * @param Certainty::* $presence
	 */
	private function slot(string $name, ControlValueResolution $resolution, string $presence): ?ComponentSlot
	{
		if ($resolution->getKind() === ControlValueResolution::KIND_VALUE) {
			return new ComponentSlot(
				$name,
				$resolution->getValueType() ?? new MixedType(),
				$presence,
				[],
				$resolution->getControlClass(),
				$resolution->isNullable(),
				$resolution->getAcceptedSetSpec(),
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
			$resolution->getAcceptedSetSpec(),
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
