<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Component\ReturnShapeSupport;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use OriPhpstan\Nette\Forms\Shape\ShapeOrigin;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Latte\Forms\ComponentNameSyntax;
use OriPhpstan\Nette\Latte\Forms\ExistenceProof;
use PHPStan\Type\VerbosityLevel;
use function array_intersect;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_pop;
use function array_slice;
use function count;
use function in_array;
use function levenshtein;
use function sort;
use function strlen;
use function strtolower;
use const SORT_STRING;

/**
 * One (renderer class, form component) pair a template's {form X} scope resolves to, with the Forms shape that
 * component builds.
 */
final class ResolvedForm
{

	public const LOOKUP_PRESENT = 'present';

	public const LOOKUP_ABSENT = 'absent';

	public const LOOKUP_UNRESOLVED = 'unresolved';

	public const WALK_OPEN = 'open';

	/** The form holds the name, or a component its own '-' segments lead through, on some paths only. */
	public const WALK_PARTLY = 'partly';

	private string $rendererClass;

	private string $formName;

	private FormShape $shape;

	private ?string $expression;

	/**
	 * @param string|null $expression the code of the renderer handing the form over as a value
	 */
	public function __construct(string $rendererClass, string $formName, FormShape $shape, ?string $expression = null)
	{
		$this->expression = $expression;
		$this->rendererClass = $rendererClass;
		$this->formName = $formName;
		$this->shape = $shape;
	}

	public function getRendererClass(): string
	{
		return $this->rendererClass;
	}

	/**
	 * The renderer of each form as tips name it: with the code handing the form over where it hands over several.
	 *
	 * @param list<self> $forms
	 * @return list<string>
	 */
	public static function owners(array $forms): array
	{
		$count = [];
		foreach ($forms as $form) {
			$count[$form->rendererClass] = ($count[$form->rendererClass] ?? 0) + 1;
		}

		$owners = [];
		foreach ($forms as $form) {
			$owners[] = $form->rendererClass
				. ($count[$form->rendererClass] > 1 && $form->expression !== null ? " ($form->expression)" : '');
		}

		return $owners;
	}

	public function isSame(self $other): bool
	{
		return $this->rendererClass === $other->rendererClass
			&& $this->expression === $other->expression
			&& (
				$this->shape === $other->shape
				|| $this->shape->describe(VerbosityLevel::cache(), true)
					=== $other->shape->describe(VerbosityLevel::cache(), true)
			);
	}

	public function getFormName(): string
	{
		return $this->formName;
	}

	public function getShape(): FormShape
	{
		return $this->shape;
	}

	public function shapeForTyping(): FormShape
	{
		$shape = $this->gateContainers($this->shape);
		if ($this->isClosed() || self::hasOwnUnknown($shape)) {
			return $shape;
		}

		return $shape->withUnknownReason(UnknownReason::UNPROVEN_COMPLETE);
	}

	private function gateContainers(FormShape $shape): FormShape
	{
		foreach ($shape->getContainers() as $name => $container) {
			$gated = $this->gateContainers($container);
			if (!self::hasOwnUnknown($gated) && !$this->isComplete($gated)) {
				$gated = $gated->withUnknownReason(UnknownReason::UNPROVEN_COMPLETE);
			}

			if ($gated !== $container) {
				$shape = $shape->withContainer((string) $name, $gated);
			}
		}

		return $shape;
	}

	private static function hasOwnUnknown(FormShape $shape): bool
	{
		return $shape->getUnknown()->hasUnknown();
	}

	/** Whether the name set of the form's root level is complete; lookup() answers for a nested reference. */
	public function isClosed(): bool
	{
		return $this->isComplete($this->shape);
	}

	/**
	 * The classes a macro under the {formContainer} chain reads its component from, the form's first, as far as the
	 * shape knows the containers.
	 *
	 * @param list<string> $containerPath
	 * @return non-empty-list<string|null>
	 */
	public function containerClasses(array $containerPath): array
	{
		$shape = $this->shape;
		$classes = [$shape->getClassName()];
		foreach ($containerPath as $name) {
			foreach (ComponentPath::split($name) as $segment) {
				$shape = $shape->getContainers()[$segment] ?? null;
				if ($shape === null) {
					return $classes;
				}
			}

			$classes[] = $shape->getClassName();
		}

		return $classes;
	}

	/**
	 * Whether a control reference names a component of this form, along the {formContainer} chain and then the '-'
	 * segments of the name.
	 *
	 * @param list<string> $containerPath
	 * @return self::LOOKUP_*
	 */
	public function lookup(array $containerPath, string $name, bool $rowsProven = false): string
	{
		$status = $this->walk($containerPath, $name, $rowsProven)[0];

		if ($status === self::WALK_PARTLY) {
			return self::LOOKUP_PRESENT;
		}

		return $status === self::WALK_OPEN ? self::LOOKUP_UNRESOLVED : $status;
	}

	/**
	 * Whether the reference's own {formContainer} chain leaves this form, so the container reference answers for it.
	 *
	 * @param array{string, int|null, list<string>} $walk
	 * @param list<string> $containerPath
	 */
	public static function leavesAt(array $walk, array $containerPath): bool
	{
		return $walk[1] !== null && $walk[1] < count($containerPath);
	}

	/**
	 * lookup() with the evidence; absence needs every shape on the path complete. A container of the chain held on some
	 * paths only is its own reference's question.
	 *
	 * @param list<string> $containerPath
	 * @param list<ExistenceProof> $proofs
	 * @param MacroSuitability|null $suitability tells which replicators create no row when read; null takes every row as held
	 * @return array{self::LOOKUP_PRESENT|self::LOOKUP_UNRESOLVED|self::WALK_PARTLY, null, list<string>}|array{self::LOOKUP_ABSENT|self::WALK_OPEN, int, list<string>} the status, the index of the segment leaving the shape, and the unknown reasons of every incomplete shape on the path
	 */
	public function walk(
		array $containerPath,
		string $name,
		bool $rowsProven = false,
		array $proofs = [],
		?MacroSuitability $suitability = null
	): array
	{
		$segments = [...$containerPath, ...ComponentPath::split($name)];
		$partly = false;
		$leaf = array_pop($segments);

		$current = $this->shape;
		$replicator = null;
		$reasons = [];

		foreach ($segments as $index => $segment) {
			if ($replicator !== null) {
				$row = self::rowAfter($replicator, $segment, $rowsProven);
				if ($row !== null) {
					$partly = $partly || (
						$index >= count($containerPath)
						&& self::mayLackRow($replicator, $segment, $suitability)
						&& !ExistenceProof::anyCovers($proofs, array_slice($segments, 0, $index + 1))
					);
					$replicator = null;
					$current = $row;

					continue;
				}

				if (!self::has($replicator->getOwn(), $segment)) {
					return [self::LOOKUP_UNRESOLVED, null, []];
				}

				$reasons = self::openedBy($replicator->getOwn(), $reasons);
				$current = $replicator->getOwn();
				$replicator = null;
			}

			if (ComponentNameSyntax::isDynamic($segment)) {
				return [self::LOOKUP_UNRESOLVED, null, []];
			}

			if ($index >= count($containerPath) && self::mayLack($current, $segment)) {
				$partly = $partly || !ExistenceProof::anyCovers($proofs, array_slice($segments, 0, $index + 1));
			}

			$containers = $current->getContainers();
			if (isset($containers[$segment])) {
				$reasons = self::openedBy($current, $reasons);
				$current = $containers[$segment];

				continue;
			}

			$replicators = $current->getReplicators();
			if (isset($replicators[$segment]) && !isset($current->getSlots()[$segment])) {
				$reasons = self::openedBy($current, $reasons);
				$replicator = $replicators[$segment];

				continue;
			}

			// A control or a component with no shape: whether the macro may address it is identify()'s question.
			if (self::has($current, $segment)) {
				return [self::LOOKUP_UNRESOLVED, null, []];
			}

			return self::missing($current, $reasons, $index);
		}

		if ($replicator !== null) {
			$row = self::rowAfter($replicator, $leaf, $rowsProven);
			if ($row === null && !self::has($replicator->getOwn(), $leaf)) {
				return [self::LOOKUP_UNRESOLVED, null, []];
			}

			$partly = $partly || (
				($row === null
					? self::mayLack($replicator->getOwn(), $leaf)
					: self::mayLackRow($replicator, $leaf, $suitability))
				&& !ExistenceProof::anyCovers($proofs, [...$segments, $leaf])
			);

			return [$partly ? self::WALK_PARTLY : self::LOOKUP_PRESENT, null, []];
		}

		if (ComponentNameSyntax::isDynamic($leaf)) {
			return [self::LOOKUP_UNRESOLVED, null, []];
		}

		if (self::has($current, $leaf)) {
			$partly = $partly || (
				self::mayLack($current, $leaf) && !ExistenceProof::anyCovers($proofs, [...$segments, $leaf])
			);

			return [$partly ? self::WALK_PARTLY : self::LOOKUP_PRESENT, null, []];
		}

		return self::missing($current, $reasons, count($segments));
	}

	/**
	 * The component WALK_PARTLY is for: the name itself or one its own '-' segments lead through.
	 *
	 * @param list<string> $containerPath
	 * @param list<ExistenceProof> $proofs
	 * @return array{ShapeOrigin, string, string|null, bool}|null where the form or container holding it comes from, its name, the name of that container and whether it is a row of a replicator
	 */
	public function partlyHeld(
		array $containerPath,
		string $name,
		array $proofs,
		MacroSuitability $suitability
	): ?array
	{
		$segments = [...$containerPath, ...ComponentPath::split($name)];
		$current = $this->shape;
		$replicator = null;
		foreach ($segments as $index => $segment) {
			$row = $replicator === null ? null : self::rowAfter($replicator, $segment, false);
			if (
				$index >= count($containerPath)
				&& ($replicator !== null && $row !== null
					? self::mayLackRow($replicator, $segment, $suitability)
					: self::mayLack($current, $segment))
				&& !ExistenceProof::anyCovers($proofs, array_slice($segments, 0, $index + 1))
			) {
				return [$current->getOrigin(), $segment, $segments[$index - 1] ?? null, $row !== null];
			}

			if ($row !== null) {
				$current = $row;
				$replicator = null;

				continue;
			}

			$replicator = $current->getReplicators()[$segment] ?? null;
			$current = $current->getContainers()[$segment] ?? ($replicator === null ? null : $replicator->getOwn());
			if ($current === null) {
				return null;
			}
		}

		return null;
	}

	/** Whether a tag naming the row by a literal reads a row nothing may have added. */
	private static function mayLackRow(
		ReplicatorShape $replicator,
		string $segment,
		?MacroSuitability $suitability
	): bool
	{
		return $suitability !== null
			&& !ComponentNameSyntax::isDynamic($segment)
			&& !$suitability->createsRows($replicator->getOwn()->getClassName());
	}

	private static function mayLack(FormShape $shape, string $name): bool
	{
		return ShapePath::heldPresence($shape, $name) === Certainty::MAYBE;
	}

	/**
	 * @param list<string> $reasons
	 * @return array{self::LOOKUP_ABSENT|self::WALK_OPEN, int, list<string>}
	 */
	private static function missing(FormShape $shape, array $reasons, int $index): array
	{
		$reasons = self::openedBy($shape, $reasons);

		return [$reasons === [] ? self::LOOKUP_ABSENT : self::WALK_OPEN, $index, $reasons];
	}

	/**
	 * @param list<string> $reasons
	 * @return list<string>
	 */
	private static function openedBy(FormShape $shape, array $reasons): array
	{
		foreach ([...$shape->getUnknown()->getReasons(), ...$shape->getUnknown()->getNameReasons()] as $reason) {
			if (!in_array($reason, $reasons, true)) {
				$reasons[] = $reason;
			}
		}

		return $reasons;
	}

	/**
	 * The row a segment after a replicator names: a proven dynamic segment, a decimal name or a valid name the closed
	 * own children lack; null for an own child or a row of an unresolved class.
	 */
	private static function rowAfter(ReplicatorShape $replicator, string $segment, bool $rowsProven): ?FormShape
	{
		if (ReturnShapeSupport::isClassNameUnresolved($replicator->getInner()->getClassName())) {
			return null;
		}

		if (ComponentNameSyntax::isDynamic($segment)) {
			return $rowsProven ? $replicator->getInner() : null;
		}

		return !self::has($replicator->getOwn(), $segment)
			&& ShapePath::isCertainRowSegment($replicator->getOwn(), $segment)
			? $replicator->getInner()
			: null;
	}

	/**
	 * Whether a literal name the form's root lacks is unresolved only because code outside the form's builder may add
	 * to it.
	 */
	public function unresolvedOnlyOutside(string $name): bool
	{
		return !ComponentNameSyntax::isDynamic($name)
			&& ComponentPath::split($name) === [$name]
			&& !self::has($this->shape, $name)
			&& $this->openOnlyOutside($this->shape);
	}

	private function openOnlyOutside(FormShape $shape): bool
	{
		$reasons = [...$shape->getUnknown()->getReasons(), ...$shape->getUnknown()->getNameReasons()];
		foreach ($reasons as $reason) {
			if ($reason !== UnknownReason::EXTERNAL_MUTATION_UNMODELLED) {
				return false;
			}
		}

		return $reasons !== [];
	}

	/**
	 * What the reference names, under the identity gate; null for an unresolvable hop, an unlisted or conflicting name.
	 * A verdict follows a hop through a container that is not definitely attached, as walk() does; the typing does not.
	 *
	 * @param list<string> $containerPath
	 */
	public function identify(
		array $containerPath,
		string $name,
		bool $rowsProven = false,
		bool $throughMaybe = false
	): ?ComponentIdentity
	{
		$segments = [...$containerPath, ...ComponentPath::split($name)];
		$leaf = array_pop($segments);

		$current = $this->shape;
		$replicator = null;

		foreach ($segments as $segment) {
			if ($replicator !== null) {
				$row = self::rowAfter($replicator, $segment, $rowsProven);
				$own = $replicator->getOwn();
				$replicator = null;
				if ($row !== null) {
					$current = $row;

					continue;
				}

				if (!self::has($own, $segment)) {
					return null;
				}

				$current = $own;
			}

			$containers = $current->getContainers();
			$replicators = $current->getReplicators();
			if (
				ComponentNameSyntax::isDynamic($segment)
				|| isset($current->getSlots()[$segment])
				|| !$this->identityKnown($current)
			) {
				return null;
			}

			if (isset($containers[$segment])) {
				if (
					!$throughMaybe
					&& ($current->getContainerPresence()[$segment] ?? Certainty::HAPPENS) !== Certainty::HAPPENS
				) {
					return null;
				}

				$current = $containers[$segment];

				continue;
			}

			if (
				!isset($replicators[$segment])
				|| (
					!$throughMaybe
					&& ($current->getReplicatorPresence()[$segment] ?? Certainty::HAPPENS) !== Certainty::HAPPENS
				)
			) {
				return null;
			}

			$replicator = $replicators[$segment];
		}

		if ($replicator !== null) {
			$row = self::rowAfter($replicator, $leaf, $rowsProven);
			if ($row !== null) {
				$class = $row->getClassName();

				return new ComponentIdentity(
					ComponentIdentity::KIND_CONTAINER,
					$class === null ? null : [$class],
					ComponentNameSyntax::isDynamic($leaf) ? null : self::similarName($replicator->getOwn(), $leaf),
				);
			}

			$current = $replicator->getOwn();
		}

		return !ComponentNameSyntax::isDynamic($leaf) && $this->identityKnown($current)
			? self::identityOf($current, $leaf)
			: null;
	}

	private static function identityOf(FormShape $shape, string $name): ?ComponentIdentity
	{
		$isContainer = array_key_exists($name, $shape->getContainers())
			|| array_key_exists($name, $shape->getReplicators());
		$isSlot = array_key_exists($name, $shape->getSlots());

		// Two branches attached the same name as different things: its kind is not knowable.
		if ($isContainer && $isSlot) {
			return null;
		}

		$containers = $shape->getContainers();
		$recordedClass = $shape->getComponentTypes()[$name] ?? null;

		if ($isContainer) {
			// A replicator has only the component-type channel; a container's own class is the narrower one.
			$class = (isset($containers[$name]) ? $containers[$name]->getClassName() : null) ?? $recordedClass;

			return new ComponentIdentity(
				ComponentIdentity::KIND_CONTAINER,
				$class === null ? null : [$class],
			);
		}

		if (!$isSlot) {
			return $recordedClass === null
				? null
				: new ComponentIdentity(ComponentIdentity::KIND_CONTROL, [$recordedClass]);
		}

		// The component-type channel is the only class evidence a type-opaque slot carries.
		$classes = $shape->getSlots()[$name]->getControlClasses();
		if ($classes === null && $recordedClass !== null) {
			$classes = [$recordedClass];
		}

		return new ComponentIdentity(ComponentIdentity::KIND_CONTROL, $classes);
	}

	private function identityKnown(FormShape $shape): bool
	{
		$reasons = $shape->getUnknown()->getReasons();

		return array_intersect(UnknownReason::LOST_FIELD_UNKNOWN_REASONS, $reasons) === []
			&& !in_array(UnknownReason::UNRESOLVED_ORIGIN, $reasons, true);
	}

	/** The certainty gate: the shape lists every component the container has, no unknown reason on either axis. */
	private function isComplete(FormShape $shape): bool
	{
		return !$shape->getUnknown()->hasUnknown() && !$shape->getUnknown()->hasNameUnknown();
	}

	private static function similarName(FormShape $shape, string $name): ?string
	{
		$names = array_map('strval', array_keys(
			$shape->getSlots() + $shape->getContainers() + $shape->getReplicators() + $shape->getComponentTypes(),
		));
		sort($names, SORT_STRING);
		$best = null;
		$bestDistance = null;
		foreach ($names as $candidate) {
			$distance = levenshtein(strtolower($candidate), strtolower($name));
			if (
				$distance > 2
				|| $distance >= strlen($candidate)
				|| (
					$bestDistance !== null
					&& $distance >= $bestDistance
				)
			) {
				continue;
			}

			$best = $candidate;
			$bestDistance = $distance;
		}

		return $best;
	}

	/** Whether the shape knows the child name in any channel; an omitted-value component (addSubmit) is only a type. */
	private static function has(FormShape $shape, string $name): bool
	{
		return array_key_exists($name, $shape->getSlots())
			|| array_key_exists($name, $shape->getContainers())
			|| array_key_exists($name, $shape->getReplicators())
			|| array_key_exists($name, $shape->getComponentTypes());
	}

}
