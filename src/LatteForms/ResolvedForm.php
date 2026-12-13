<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Component\ReturnShapeSupport;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Latte\Forms\ComponentNameSyntax;
use function array_intersect;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_pop;
use function count;
use function in_array;
use function levenshtein;
use function sort;
use function strlen;
use function strtolower;
use const SORT_STRING;

// One (renderer class, form component) pair a template's {form X} scope resolves to, together with
// the Forms shape that component builds.
//
// THE CERTAINTY GATE lives in isComplete(), applied by isClosed() at the root and re-applied by
// lookup() at every container it descends through. It answers one question only: is the shape's NAME
// SET complete? Presence is a different axis and deliberately not part of it - a MAYBE slot is a
// conditionally attached component whose name IS known, so it can never be reported absent and hides
// no other name. A hop through a container that is not definitely attached is followed like PHPStan
// follows an optional key of an array shape: where the container is there, it holds what its shape says.
final class ResolvedForm
{

	public const LOOKUP_PRESENT = 'present';

	public const LOOKUP_ABSENT = 'absent';

	public const LOOKUP_UNRESOLVED = 'unresolved';

	public const WALK_OPEN = 'open';

	private string $rendererClass;

	private string $formName;

	private FormShape $shape;

	public function __construct(string $rendererClass, string $formName, FormShape $shape)
	{
		$this->rendererClass = $rendererClass;
		$this->formName = $formName;
		$this->shape = $shape;
	}

	public function getRendererClass(): string
	{
		return $this->rendererClass;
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
				$shape = $shape->withContainer($name, $gated);
			}
		}

		return $shape;
	}

	private static function hasOwnUnknown(FormShape $shape): bool
	{
		return $shape->getUnknown()->hasUnknown();
	}

	// Whether this form's OWN name set is complete. A nested container carries its own UnknownInfo
	// which the root shape never reports, so this answers for the root level only - lookup() is the
	// absence oracle, re-applying the same predicate at every container it descends into.
	public function isClosed(): bool
	{
		return $this->isComplete($this->shape);
	}

	// Whether a control reference names a component of this form. The two sources of nesting
	// concatenate: the lexical {formContainer} chain first, then the '-' segments of the name, which
	// Nette\ComponentModel\Container::getComponent() explodes at runtime. All but the last segment
	// are container hops. A hop through a replicator continues into its own children or into a row
	// (rowAfter()); a dynamic segment anywhere else is unresolved.

	/**
	 * @param list<string> $containerPath
	 * @return self::LOOKUP_*
	 */
	public function lookup(array $containerPath, string $name, bool $rowsProven = false): string
	{
		$status = $this->walk($containerPath, $name, $rowsProven)[0];

		return $status === self::WALK_OPEN ? self::LOOKUP_UNRESOLVED : $status;
	}

	// Whether the reference's own {formContainer} chain leaves this form, as PHPStan's nested offset on an array shape
	// reports the outer offset alone: the container reference answers for it, the reference below it has nothing on
	// this form to be judged against.

	/**
	 * @param array{string, int|null, list<string>} $walk
	 * @param list<string> $containerPath
	 */
	public static function leavesAt(array $walk, array $containerPath): bool
	{
		return $walk[1] !== null && $walk[1] < count($containerPath);
	}

	// lookup() with the evidence: where the path leaves the shape, and why a name it lacks is not certainly absent.
	// OPEN is a segment the shapes on the path do not list while one of them is not complete, with the unknown reasons
	// of every such shape; UNRESOLVED a path with no answer at all (a dynamic segment, a hop through a control).
	//
	// Absence needs EVERY shape on the path to be complete, not only the one holding the leaf: a
	// root-level container_reference records a container the analyser handed off WITHOUT being
	// able to say which, so any child below it may be missing components of its own. Membership
	// stays trustworthy either way - a name an incomplete shape does list really is there.

	/**
	 * @param list<string> $containerPath
	 * @return array{self::LOOKUP_PRESENT|self::LOOKUP_UNRESOLVED, null, list<string>}|array{self::LOOKUP_ABSENT|self::WALK_OPEN, int, list<string>}
	 */
	public function walk(array $containerPath, string $name, bool $rowsProven = false): array
	{
		$segments = [...$containerPath, ...ComponentPath::split($name)];
		$leaf = array_pop($segments);

		$current = $this->shape;
		$replicator = null;
		$reasons = [];

		foreach ($segments as $index => $segment) {
			if ($replicator !== null) {
				$row = self::rowAfter($replicator, $segment, $rowsProven);
				if ($row !== null) {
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

			// A known name that is not a traversable container - a control, or a component with no
			// shape. Whether the macro may address it that way is the type-aware question.
			if (self::has($current, $segment)) {
				return [self::LOOKUP_UNRESOLVED, null, []];
			}

			return self::missing($current, $reasons, $index);
		}

		if ($replicator !== null) {
			return self::rowAfter($replicator, $leaf, $rowsProven) !== null || self::has($replicator->getOwn(), $leaf)
				? [self::LOOKUP_PRESENT, null, []]
				: [self::LOOKUP_UNRESOLVED, null, []];
		}

		if (ComponentNameSyntax::isDynamic($leaf)) {
			return [self::LOOKUP_UNRESOLVED, null, []];
		}

		if (self::has($current, $leaf)) {
			return [self::LOOKUP_PRESENT, null, []];
		}

		return self::missing($current, $reasons, count($segments));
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

	// The row a segment after a replicator names, the replicator row rule of 2026-11-27: a dynamic segment the
	// analysis of its macro proved an int or a non-constant string (a key of getContainers()), a decimal
	// name, or a valid name the replicator's closed own children lack - createComponent() creates a row for each.
	// A constant name the own children hold is that own child, never a row. A row of a class the analysis did not
	// resolve is not followed, as FormShapeProjector::replicatorType() types none.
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

	// Whether a name the form itself lacks (no container path) is unresolved only because code outside the form's
	// builder may mutate it: the adds of first-party code to the renderer's form decide. A value names no such name, so
	// nothing outside is judged for it.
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

	// WHAT the reference names, for the consumer that asks whether the macro fits the component
	// rather than whether the component exists. Null whenever that question has no definite answer:
	// an unresolvable hop, a name the shape does not list (which is lookup()'s question, not this
	// one), a name two branches disagree about, or an identity the gate below refuses to trust.
	//
	// THE GATE IS A DIFFERENT ONE FROM isComplete(), on purpose. Absence needs the shape's name set
	// to be COMPLETE - one unenumerated build step and a missing name proves nothing. Identity needs
	// only that a name the shape DOES list still means what it says, which no amount of unenumerated
	// ADDING can change: Container::addComponent() throws on a duplicate name, so a step the walk
	// could not read cannot rebind a name the walk did read. What can is a step that LOST one, and
	// the Forms extension already names that set - UnknownReason::LOST_FIELD_UNKNOWN_REASONS, the
	// constant its own does-not-exist rule reads, plus the unresolved-origin reason that rule adds
	// inline - together with the external mutation the same rule's gate asks the index about
	// (removeComponent() reaching in from outside the builder is a rebind like any other).
	//
	// The consequence is deliberate and is the whole reach story of this check: a form the analyser
	// could not finish enumerating still answers what its known components ARE.

	/**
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

		// Two branches that attached the same name as different things - the one case where the
		// shape carries both channels for one name, and the one case where its kind is not knowable.
		if ($isContainer && $isSlot) {
			return null;
		}

		$containers = $shape->getContainers();
		$recordedClass = $shape->getComponentTypes()[$name] ?? null;

		if ($isContainer) {
			// A replicator carries no shape of its own to read a class off, only the component-type
			// channel; a container carries both, and its own is the narrower one.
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

		// A slot's own control classes first (an add* whose control the catalog placed), then the
		// component-type channel, which is the ONLY class evidence a type-opaque slot ever carries.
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

	// The certainty gate. Complete = the shape lists every component the container really has: no unknown reason on
	// either axis. A value-axis reason records a build step the analyser could not enumerate - an unread call receiving
	// the form, an unread creator (`addComponent($factory->create())` of a factory it does not read), a bail-out; the
	// name axis records a component attached under a name it could not read (addSubmit($dynamic)), which contributes no
	// value and so is invisible to the value axis. Mutation from outside the builder is folded into the shape as a
	// reason too. A shape with nothing in it and no reason is a form the trace read whole and proved empty
	// (`return new AppForm();`, a constructor adding nothing), so it is closed like any other.
	private function isComplete(FormShape $shape): bool
	{
		return !$shape->getUnknown()->hasUnknown() && !$shape->getUnknown()->hasNameUnknown();
	}

	private static function similarName(FormShape $shape, string $name): ?string
	{
		// A decimal name is an int key of the shape's maps.
		// @phpstan-ignore cast.useless
		$names = array_map(static fn ($name): string => (string) $name, [
			...array_keys($shape->getSlots()),
			...array_keys($shape->getContainers()),
			...array_keys($shape->getReplicators()),
			...array_keys($shape->getComponentTypes()),
		]);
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

	// Every child name the shape knows, across all four channels. getComponentTypes() is
	// load-bearing rather than redundant: an omitted-value component (addSubmit, addImageButton,
	// addProtection, addReCaptcha) contributes NO slot at all, only a component type - and buttons
	// are one of the most referenced kinds in templates.
	private static function has(FormShape $shape, string $name): bool
	{
		return array_key_exists($name, $shape->getSlots())
			|| array_key_exists($name, $shape->getContainers())
			|| array_key_exists($name, $shape->getReplicators())
			|| array_key_exists($name, $shape->getComponentTypes());
	}

}
