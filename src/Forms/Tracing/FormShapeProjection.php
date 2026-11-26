<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use Nette\Forms\Container;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Cache\TypeCanonicalizer;
use OriPhpstan\Nette\Forms\Catalog\ControlValueResolution;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Shape\ComponentSlot;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use OriPhpstan\Nette\Forms\Shape\UnknownInfo;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Nette\Tracing\Compose\ValueId;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use function count;

/**
 * A traced form as the Forms shape (FormShape): the children the tree holds under the container's identity - their
 * names, presence and classes, a container nested, a replicator with its row (the row factory run with a row) and its
 * own children - and each control's value from its record (FieldValues). Why the tree may hold children the path
 * does not name becomes the shape's unknown reasons.
 */
final class FormShapeProjection
{

	public const STORED_CALLBACK = 'a handler stored on an event the trace does not run may add a child later';

	private const OPEN_REASONS = [
		self::STORED_CALLBACK => UnknownReason::CALLBACK_TIMING,
		ComponentTreeState::DYNAMIC_NAME => UnknownReason::DYNAMIC_NAME,
		ComponentTreeState::ESCAPED => UnknownReason::UNFOLLOWED_CALL,
		ComponentTreeState::OVERRIDE => UnknownReason::UNFOLLOWED_CALL,
		ComponentTreeState::UNREAD_CREATOR => UnknownReason::UNRESOLVED_ORIGIN,
	];

	private ReflectionProvider $reflectionProvider;

	private ControlAnnotationValueTypeReader $catalog;

	private FieldValues $values;

	/** @var callable(string, string, string): (FormShape|null) */
	private $rows;

	/**
	 * @param callable(string, string, string): (FormShape|null) $rows the row shape of a replicator (its identity,
	 * the name it is held under by its parent, the parent) when its row factory is known
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		ControlAnnotationValueTypeReader $catalog,
		FieldValues $values,
		callable $rows
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->catalog = $catalog;
		$this->values = $values;
		$this->rows = $rows;
	}

	/**
	 * @param non-empty-array<string, true> $ids
	 */
	public function project(FormsTraceState $state, array $ids, string $entryClass): FormShape
	{
		$shape = null;
		foreach ($ids as $id => $_) {
			$one = $this->container($state, $id, $id === ValueId::ENTRY ? $entryClass : $this->classOf($id), 0);
			$shape = $shape === null ? $one : $shape->joinBranch($one);
		}

		return TypeCanonicalizer::canonicalizeShape($shape);
	}

	private function container(FormsTraceState $state, string $id, ?string $class, int $depth): FormShape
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
			if ($presence === Certainty::NEVER) {
				continue;
			}

			// A name held as children of different kinds (a container on one path, a control on another) holds each
			// kind on some paths only.
			if ($presence === Certainty::UNKNOWN || ($presence === Certainty::HAPPENS && $this->kinds($held) > 1)) {
				$presence = Certainty::MAYBE;
			}

			foreach ($held === [] ? ['' => true] : $held as $child => $__) {
				$childClass = $child === '' ? null : $this->classOf($child);
				$record = $child === '' ? null : $state->record($child);
				if (
					$childClass !== null
					&& $this->reflectionProvider->getClass($childClass)->is(
						Container::class,
					)
					&& $depth < 8
				) {
					$replicator = $this->catalog->replicatorMetaForContainerType(new ObjectType($childClass));
					$own = $this->container($state, $child, $childClass, $depth + 1);
					if ($replicator !== null) {
						$row = ($this->rows)($child, $name, $id)
							?? FormShape::empty($replicator->getContainerClass())
								->withUnknownReason(UnknownReason::NON_ENUMERABLE_CLOSURE);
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
