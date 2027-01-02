<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use Nette\ComponentModel\Container as ModelContainer;
use Nette\ComponentModel\IComponent;
use Nette\NotImplementedException;
use OriPhpstan\Nette\Component\Attachment\ParentAccessors;
use OriPhpstan\Nette\Component\ComponentExistenceRule;
use OriPhpstan\Nette\Component\Model\AttachmentTransitions;
use OriPhpstan\Nette\Component\Model\FormFactories;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTree;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeModel;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Nette\NetteTracing\HierarchyOverrides;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Nette\Support\MagicProperties;
use OriPhpstan\Trace\Compose\BudgetListener;
use OriPhpstan\Trace\Compose\ConditionOutcomes;
use OriPhpstan\Trace\Compose\Flow;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\OpaqueCall;
use OriPhpstan\Trace\Compose\PathState;
use OriPhpstan\Trace\Compose\PositionEffects;
use OriPhpstan\Trace\Compose\TerminatingOperations;
use OriPhpstan\Trace\Compose\TraceHooks;
use OriPhpstan\Trace\Compose\ValueId;
use OriPhpstan\Trace\Compose\Values;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Includes\IncludeAnswer;
use OriPhpstan\Trace\Includes\IncludeReach;
use OriPhpstan\Trace\Ir\Leaf;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\NullableType;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Unset_;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionMethod;
use ReflectionNamedType;
use function array_key_exists;
use function array_key_first;
use function array_unique;
use function array_values;
use function assert;
use function count;
use function in_array;
use function is_string;
use function spl_object_id;
use function strtolower;

/**
 * The component attachment domain on the Nette model: `new` creates a detached component, the component model's calls
 * attach and detach it, a value out of sight may be attached by anyone, parent accessors record their receiver.
 */
final class AttachmentTraceHooks implements
	TraceHooks,
	TerminatingOperations,
	ConditionOutcomes,
	PositionEffects,
	BudgetListener
{

	private const CALL_RESULT = "\0call:";

	private const UNDER = 'under';

	private const NOT_UNDER = 'notUnder';

	private const NO_PARENT = 'noParent';

	private const NOT_UNDER_CLASS = 'notUnderClass';

	/**
	 * Internal functions invoking the callable they are given with the other arguments, which the core follows.
	 */
	private const INVOKING_FUNCTIONS = ['call_user_func', 'call_user_func_array'];

	/**
	 * Internal functions reading their arguments without keeping them.
	 */
	private const READING_FUNCTIONS = [
		'assert',
		'count',
		'get_class',
		'get_object_vars',
		'get_parent_class',
		'is_a',
		'is_object',
		'is_subclass_of',
		'method_exists',
		'property_exists',
		'spl_object_hash',
		'spl_object_id',
	];

	private ReflectionProvider $reflectionProvider;

	private NetteModel $nette;

	private CallResolver $calls;

	private MethodSummaries $summaries;

	/** @var array<int, IncludeReach> */
	private array $includeReaches = [];

	private string $entryFile;

	private int $entryPosition;

	/** @var array<int, Stmt> */
	private array $callStatements;

	/** @var array<int, StatementMentions> */
	private array $mentions = [];

	/** @var array<int, Leaf> */
	private array $leaves = [];

	/** @var array<int, AttachmentVerdict> */
	private array $verdicts = [];

	/** @var array<string, array{Certainty::*, list<string>, bool, bool|null, bool}> */
	private array $reads = [];

	/** @var array<string, array{non-empty-list<string>, list<string>}|null> */
	private array $clones = [];

	/** @var array<string, list<list<array{string|null, list<string>}>>|null> */
	private array $deferred = [];

	/** @var array<string, array{int, int, int, int}> */
	private array $outcomes = [];

	/** @var array<int, array{PropertyFetch, PropertyFetch, ReflectionMethod, MethodCall|NullsafeMethodCall|StaticCall}> */
	private array $detaches = [];

	/** @var array<int, int> the detaching call by the argument standing for its listeners */
	private array $detaching = [];

	private bool $budgetSpent = false;

	private ComponentTreeModel $tree;

	private HierarchyOverrides $overrides;

	/** @param array<int, Stmt> $callStatements */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		NetteModel $nette,
		CallResolver $calls,
		VendorBoundary $boundary,
		MethodSummaries $summaries,
		string $entryFile,
		int $entryPosition,
		array $callStatements,
		?Finality $finality = null
	)
	{
		$this->overrides = new HierarchyOverrides($finality, $boundary);
		$this->reflectionProvider = $reflectionProvider;
		$this->nette = $nette;
		$this->calls = $calls;
		$this->summaries = $summaries;
		$this->entryFile = $entryFile;
		$this->entryPosition = $entryPosition;
		$this->callStatements = $callStatements;
		$this->tree = new ComponentTreeModel($reflectionProvider, $this->overrides, true);
	}

	/**
	 * The class hierarchy values the closed-project answers of mayOverride() rest on.
	 *
	 * @return list<array{string, string}>
	 */
	public function getValueDependencies(): array
	{
		return $this->overrides->getValueDependencies();
	}

	/**
	 * The tips of the closed-project answers the trace rests on.
	 *
	 * @return list<string>
	 */
	public function getClosedTips(): array
	{
		return $this->overrides->getTips();
	}

	/**
	 * @return array<int, AttachmentVerdict>
	 */
	public function getVerdicts(): array
	{
		return $this->verdicts;
	}

	/**
	 * @return array<string, array{Certainty::*, list<string>, bool, bool|null, bool}>
	 */
	public function getReads(): array
	{
		return $this->reads;
	}

	/**
	 * The files of the declarations the reads rest on beside the bodies the trace entered.
	 *
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		return $this->tree->getMultipliers()->getReadFiles();
	}

	/**
	 * @return array<string, array{non-empty-list<string>, list<string>}|null>
	 */
	public function getClones(): array
	{
		return $this->clones;
	}

	/**
	 * The clones of `$this` some path reaching them proves only once the class's children of a name are known.
	 *
	 * @return array<string, list<list<array{string|null, list<string>}>>|null> per path the alternatives proving it (a
	 *   name every object of which `$this` holds under it must be a form, with the forms the path holds there; null for
	 *   a path the trace proves alone); null where a path proves nothing
	 */
	public function getDeferred(): array
	{
		return $this->deferred;
	}

	/**
	 * The conditions of the traced body the core handed assume() on the way into code, by RefusedArms::key(); none once
	 * the trace spent its budget.
	 *
	 * @return array<string, array{int, int, int, int}> paths handed and refused, on true and on false
	 */
	public function getOutcomes(): array
	{
		return $this->budgetSpent ? [] : $this->outcomes;
	}

	public function budgetSpent(string $reason): void
	{
		$this->budgetSpent = true;
	}

	private function isEntry(Frame $frame): bool
	{
		return $frame->getCallSite() === ''
			&& $frame->getFile() === $this->entryFile
			&& $frame->getNode()->getStartFilePos() === $this->entryPosition;
	}

	/**
	 * The forms containers a clone in the traced body copies as children or under children, which the component model's
	 * Container::__clone() clones and nette/forms' refuses; a path it is proven on ends there by the throw.
	 *
	 * @return non-empty-list<string>|null the classes of the forms and of the children between, joined over the paths
	 *   reaching the clone
	 */
	public function throwsAt(Expr $operation, Frame $frame, PathState $state): ?array
	{
		if (!$this->isEntry($frame)) {
			return null;
		}

		$cloned = self::clonedBy($operation);
		if ($cloned === null) {
			return null;
		}

		$key = AttachmentTrace::cloneKey($operation);
		$proven = AttachmentTrace::holdsValueOf($cloned) ? $this->formsCopied($cloned, $frame, $state) : null;
		$found = $proven;
		if (array_key_exists($key, $this->clones)) {
			$known = $this->clones[$key];
			$found = $known === null || $found === null
				? null
				: [
					array_values(array_unique([...$known[0], ...$found[0]])),
					array_values(array_unique([...$known[1], ...$found[1]])),
				];
		}

		$this->clones[$key] = $found;
		$alternatives = $proven !== null
			? [[null, $proven[0]]]
			: $this->waitingOnNames($cloned, $frame, $state);
		if (!array_key_exists($key, $this->deferred) || $this->deferred[$key] !== null) {
			$this->deferred[$key] = $alternatives === [] ? null : [...($this->deferred[$key] ?? []), $alternatives];
		}

		return $proven !== null && $this->clonesChildrenOfAll($cloned, $proven[1], $frame, $state)
			? [NotImplementedException::class]
			: null;
	}

	/**
	 * For a clone of `$this` alone, of a class keeping the component model's Container::__clone(): each name held for
	 * certain whose objects are forms the trace created besides a child an earlier method added; none otherwise.
	 *
	 * @return list<array{string, list<string>}>
	 */
	private function waitingOnNames(Expr $cloned, Frame $frame, PathState $state): array
	{
		if (
			Values::of($cloned, $frame, $state, $this) !== [ValueId::ENTRY => true]
			|| !self::clonesChildren($frame->getEntryClass())
		) {
			return [];
		}

		$tree = ComponentTreeModel::tree($state);
		$waiting = [];
		foreach ($tree->children(ValueId::ENTRY) as $name => [$presence, $held]) {
			$name = (string) $name;
			$later = ComponentTree::childId(ValueId::ENTRY, $name);
			if (
				$presence !== Certainty::HAPPENS
				|| $later === null
				|| !isset($held[$later])
				|| ComponentTree::isJoined($name)
				|| ComponentTreeState::isGuarded($name)
			) {
				continue;
			}

			$forms = [];
			foreach ($held as $object => $_) {
				if ($object === $later) {
					continue;
				}

				$form = $this->keptForm($object);
				if ($form === null) {
					continue 2;
				}

				$forms[] = $form;
			}

			$waiting[] = [$name, array_values(array_unique($forms))];
		}

		return $waiting;
	}

	/**
	 * The class of a forms container the trace created keeping nette/forms' Container::__clone(); null otherwise.
	 */
	private function keptForm(string $object): ?string
	{
		$class = ValueId::isAllocation($object) ? ValueId::allocatedClass($object) : null;
		if ($class === null || !$this->reflectionProvider->hasClass($class)) {
			return null;
		}

		$reflection = $this->reflectionProvider->getClass($class);

		return $reflection->is(ComponentExistenceRule::FORMS_CONTAINER)
			&& $reflection->hasNativeMethod('__clone')
			&& $reflection->getNativeMethod('__clone')->getDeclaringClass()->getName()
				=== ComponentExistenceRule::FORMS_CONTAINER
			? $class
			: null;
	}

	/**
	 * Every object the value may be and every child between it and a form is of a class keeping the component model's
	 * Container::__clone(), which clones every child attached.
	 *
	 * @param list<string> $between
	 */
	private function clonesChildrenOfAll(Expr $cloned, array $between, Frame $frame, PathState $state): bool
	{
		foreach ($between as $class) {
			if (!$this->reflectionProvider->hasClass($class)) {
				return false; // @codeCoverageIgnore reflection knows every class the callers pass
			}

			if (!self::clonesChildren($this->reflectionProvider->getClass($class))) {
				return false;
			}
		}

		foreach (Values::of($cloned, $frame, $state, $this) as $id => $_) {
			$class = $id === ValueId::ENTRY
				? $frame->getEntryClass()
				: (ValueId::isAllocation($id) && $this->reflectionProvider->hasClass(ValueId::allocatedClass($id))
					? $this->reflectionProvider->getClass(ValueId::allocatedClass($id))
					: null);
			if ($class === null || !self::clonesChildren($class)) {
				return false;
			}
		}

		return true;
	}

	private static function clonedBy(Expr $operation): ?Expr
	{
		if ($operation instanceof Clone_) {
			return $operation->expr;
		}

		if (
			$operation instanceof FuncCall
			&& $operation->name instanceof Name
			&& $operation->name->toLowerString() === 'clone'
			&& !$operation->isPartialFunctionApplication()
			&& isset($operation->getArgs()[0])
			&& !$operation->getArgs()[0]->unpack
		) {
			return $operation->getArgs()[0]->value;
		}

		return null;
	}

	/**
	 * @return array{non-empty-list<string>, list<string>}|null
	 */
	private function formsCopied(Expr $cloned, Frame $frame, PathState $state): ?array
	{
		$ids = Values::of($cloned, $frame, $state, $this);
		if ($ids === []) {
			return null;
		}

		$tree = ComponentTreeModel::tree($state);
		$forms = [];
		$between = [];
		foreach ($ids as $id => $_) {
			$copied = $this->formsUnder($id, $tree, 0);
			if ($copied === null) {
				return null;
			}

			$forms = [...$forms, ...$copied[0]];
			$between = [...$between, ...$copied[1]];
		}

		return [array_values(array_unique($forms)), array_values(array_unique($between))];
	}

	/**
	 * The forms containers the trace created that the container holds as a child for certain, or under such a child
	 * every object of which is a component-model container the trace created holding one in turn.
	 *
	 * @return array{non-empty-list<string>, list<string>}|null with the classes of those children; null where it holds
	 *   none on the path
	 */
	private function formsUnder(string $id, ComponentTreeState $tree, int $depth): ?array
	{
		if (!$tree->tracks($id) || $depth > 8) {
			return null;
		}

		$forms = [];
		$between = [];
		foreach ($tree->children($id) as [$presence, $held]) {
			$child = $presence === Certainty::HAPPENS ? $this->formsOfChild($held, $tree, $depth) : null;
			if ($child !== null) {
				$forms = [...$forms, ...$child[0]];
				$between = [...$between, ...$child[1]];
			}
		}

		return $forms === [] ? null : [$forms, $between];
	}

	/**
	 * @param array<string, true> $held
	 * @return array{non-empty-list<string>, list<string>}|null
	 */
	private function formsOfChild(array $held, ComponentTreeState $tree, int $depth): ?array
	{
		$forms = [];
		$between = [];
		foreach ($held as $object => $_) {
			$class = ValueId::isAllocation($object) ? ValueId::allocatedClass($object) : null;
			if ($class === null || !$this->reflectionProvider->hasClass($class)) {
				return null;
			}

			$reflection = $this->reflectionProvider->getClass($class);
			if ($reflection->is(ComponentExistenceRule::FORMS_CONTAINER)) {
				if (
					!$reflection->hasNativeMethod('__clone')
					|| $reflection->getNativeMethod('__clone')->getDeclaringClass()->getName()
						!== ComponentExistenceRule::FORMS_CONTAINER
				) {
					return null;
				}

				$forms[] = $class;

				continue;
			}

			$under = $reflection->is(ModelContainer::class) ? $this->formsUnder($object, $tree, $depth + 1) : null;
			if ($under === null) {
				return null;
			}

			$forms = [...$forms, ...$under[0]];
			$between = [...$between, $class, ...$under[1]];
		}

		return $forms === [] ? null : [$forms, $between];
	}

	/**
	 * The class keeps the component model's Container::__clone(), which clones every child attached.
	 */
	private static function clonesChildren(ClassReflection $class): bool
	{
		return $class->is(ModelContainer::class)
			&& $class->hasNativeMethod('__clone')
			&& $class->getNativeMethod('__clone')->getDeclaringClass()->getName() === ModelContainer::class;
	}

	public function leaf(Stmt $stmt, Frame $frame, PathState $state): PathState
	{
		$leaf = $this->leaves[spl_object_id($stmt)] ??= new Leaf($stmt);

		return $this->ended($leaf, $leaf->getAssignments(), $frame, $state);
	}

	public function splitLeaf(Leaf $leaf, Frame $frame, PathState $state): PathState
	{
		return $this->ended($leaf, $leaf->getCompleted(), $frame, $state);
	}

	public function called(CallLike $call, Frame $frame, PathState $state): PathState
	{
		return $state;
	}

	/**
	 * An assignment of a split statement where it runs: an attachment by an element store and the object a local holds.
	 */
	public function assigned(Expr $assignment, Frame $frame, PathState $state): PathState
	{
		$domain = self::domain($state);
		if (
			($assignment instanceof Assign || $assignment instanceof AssignOp\Coalesce)
			&& $this->isContainerOffset($assignment->var, $frame, $state)
		) {
			$domain = $this->attached($domain, $assignment->expr, $frame, $state, AttachmentTraceState::ATTACHED);
		}

		return $state->withDomain($this->assignedLocal($domain, $domain, $assignment, false, $frame, $state));
	}

	/**
	 * @param list<Assign|AssignRef|AssignOp> $completed
	 */
	private function ended(Leaf $leaf, array $completed, Frame $frame, PathState $state): PathState
	{
		$stmt = $leaf->getStmt();
		$state = $this->tree->stored($stmt, $frame, NetteModel::afterStatement($stmt, $state), $this);
		$domain = self::domain($state);
		$activation = $frame->activation();
		$mentions = $this->mentions($stmt);

		$escaping = $this->escaping($mentions, $frame, $state);
		$escape = AttachmentTraceState::ESCAPED | ($mentions->calls() ? AttachmentTraceState::UNKNOWN : 0);
		foreach ($escaping as $object => $_) {
			$domain = $domain->withAdded($object, $escape);
		}

		foreach ($mentions->getPoisoned() as $name => $_) {
			$domain = $domain->withPoisoned($activation, $name);
		}

		if ($mentions->reachesAllLocals()) {
			$domain = $domain->withPoisoned($activation, null);
		} elseif ($mentions->includes()) {
			$reach = $this->includeReaches[spl_object_id($stmt)] ??= IncludeReach::of($stmt, $frame, $this->summaries);
			if ($reach->reachesEverything()) {
				$domain = $domain->withPoisoned($activation, null);
			} else {
				foreach ($reach->getVariables() as $name) {
					if ($name !== IncludeAnswer::THIS) {
						$domain = $domain->withPoisoned($activation, $name);
					}
				}
			}
		}

		$delivered = [];
		if ($leaf->isSplit()) {
			foreach ($leaf->getAssignments() as $assignment) {
				$delivered[spl_object_id($assignment->var)] = true;
			}

			foreach ($completed as $assignment) {
				unset($delivered[spl_object_id($assignment->var)]);
			}
		}

		foreach ($mentions->getStores() as [$kind, $target, $value]) {
			if (
				$kind === StatementMentions::DIMENSION_STORE
				&& !isset($delivered[spl_object_id($target)])
				&& $this->isContainerOffset($target, $frame, $state)
			) {
				$domain = $this->attached($domain, $value, $frame, $state, AttachmentTraceState::ATTACHED);
			}
		}

		$pending = $domain;
		foreach ($completed as $assignment) {
			$pending = $this->assignedLocal(
				$pending,
				$domain,
				$assignment,
				$mentions->isConditional($assignment),
				$frame,
				$state,
			);
		}

		$domain = $pending;
		if ($stmt instanceof Unset_) {
			foreach ($stmt->vars as $var) {
				if ($var instanceof Variable && is_string($var->name)) {
					$domain = $domain->withExact($activation, $var->name, AttachmentTraceState::NOT_EXACT);
				}
			}
		}

		if ($stmt instanceof Return_) {
			$caller = $frame->getCaller();
			$call = $frame->getCall();
			if ($caller !== null && $call !== null) {
				$returned = $stmt->expr === null ? null : $this->exactOf($stmt->expr, $frame, $state, $domain);
				$domain = $domain->withExact(
					$caller->activation(),
					ValueId::result($call),
					$returned ?? AttachmentTraceState::NOT_EXACT,
				);
			}
		}

		return $state->withDomain($domain->withoutExact($activation, self::CALL_RESULT));
	}

	/**
	 * @param Assign|AssignRef|AssignOp $assignment
	 */
	private function assignedLocal(
		AttachmentTraceState $pending,
		AttachmentTraceState $before,
		Expr $assignment,
		bool $conditional,
		Frame $frame,
		PathState $state
	): AttachmentTraceState
	{
		$target = $assignment->var;
		$activation = $frame->activation();
		if ($target instanceof List_ || $target instanceof Expr\Array_) {
			foreach ($target->items as $item) {
				if ($item !== null && $item->value instanceof Variable && is_string($item->value->name)) {
					$pending = $pending->withExact($activation, $item->value->name, AttachmentTraceState::NOT_EXACT);
				}
			}

			return $pending;
		}

		if (!$target instanceof Variable || !is_string($target->name)) {
			return $pending;
		}

		$held = null;
		if ($assignment instanceof Assign && !$conditional) {
			$held = $this->exactOf($assignment->expr, $frame, $state, $before);
		}

		return $pending->withExact($activation, $target->name, $held ?? AttachmentTraceState::NOT_EXACT);
	}

	/**
	 * The one object an expression is on every path joined here, verified against the locals the core keeps.
	 */
	public function exactOf(Expr $expr, Frame $frame, PathState $state, ?AttachmentTraceState $domain = null): ?string
	{
		$domain ??= self::domain($state);
		$activation = $frame->activation();
		if ($expr instanceof Assign) {
			return $this->exactOf($expr->expr, $frame, $state, $domain);
		}

		if ($expr instanceof Variable) {
			if (!is_string($expr->name)) {
				return null;
			}

			if ($expr->name === 'this') {
				return $this->exactThis($frame, $state, $domain);
			}

			if ($domain->isPoisoned($activation, $expr->name)) {
				return null;
			}

			$held = $domain->exact($activation, $expr->name);
			if ($held === null) {
				$held = $this->boundParameter($expr->name, $frame, $state, $domain);
			}

			return $held !== null && self::holdsOnly($state->local($activation, $expr->name), $held) ? $held : null;
		}

		if ($expr instanceof New_) {
			$held = $state->local($activation, ValueId::result($expr));
			$object = count($held) === 1 ? array_key_first($held) : null;

			return $object !== null && ValueId::isAllocation($object) ? $object : null;
		}

		$read = $this->tree->childRead($expr, $frame);
		if ($read !== null) {
			$parent = $this->exactOf($read[0], $frame, $state, $domain);
			$child = $parent === null ? null : $this->tree->heldChildOf($expr, $parent, $frame, $state);
			if ($child !== null && $domain->attachment($child) !== null) {
				return $child;
			}
		}

		if ($expr instanceof CallLike) {
			$held = $domain->exact($activation, ValueId::result($expr));

			return $held !== null
				&& $held !== AttachmentTraceState::NOT_EXACT
				&& self::holdsOnly($state->local($activation, ValueId::result($expr)), $held)
				? $held
				: null;
		}

		return null;
	}

	private function exactThis(Frame $frame, PathState $state, AttachmentTraceState $domain): ?string
	{
		if ($frame->isFree()) {
			return null;
		}

		if (!$frame->isForeign()) {
			return ValueId::ENTRY;
		}

		$caller = $frame->getCaller();
		$call = $frame->getCall();
		if ($caller === null || $call === null) {
			return null;
		}

		$receiver = $call instanceof New_
			? $call
			: ($call instanceof MethodCall || $call instanceof NullsafeMethodCall ? $call->var : null);
		$held = $receiver === null ? null : $this->exactOf($receiver, $caller, $state, $domain);

		return $held !== null && self::holdsOnly($state->local($frame->activation(), ValueId::THIS), $held)
			? $held
			: null;
	}

	private function boundParameter(string $name, Frame $frame, PathState $state, AttachmentTraceState $domain): ?string
	{
		$caller = $frame->getCaller();
		$bound = $caller === null ? null : $frame->boundParameter($name);

		return $bound === null || $bound[1] !== $caller ? null : $this->exactOf($bound[0], $caller, $state, $domain);
	}

	/**
	 * @param array<string, true> $ids
	 */
	private static function holdsOnly(array $ids, string $object): bool
	{
		return count($ids) === 1 && isset($ids[$object]);
	}

	/**
	 * @return array<string, true>
	 */
	private function escaping(StatementMentions $mentions, Frame $frame, PathState $state): array
	{
		$expressions = $mentions->getEscaping();
		foreach ($mentions->getStores() as [$kind, $target, $value]) {
			if ($kind === StatementMentions::PROPERTY_STORE) {
				assert($target instanceof PropertyFetch);
				if (!$this->keepsField($target, $frame, $state)) {
					$expressions[] = $value;
				}

				continue;
			}

			if (!$this->keepsElement($target, $frame, $state)) {
				$expressions[] = $value;
			}
		}

		foreach ($mentions->getFunctionCalls() as $call) {
			if ($call->isPartialFunctionApplication() || $this->keepsArguments($call)) {
				foreach ($call->getRawArgs() as $arg) {
					if ($arg instanceof Arg) {
						$expressions[] = $arg->value;
					}
				}
			}
		}

		foreach ($mentions->getMagicFetches() as [$object, $fetch]) {
			if ($this->mayRunMagic($object, $fetch, $frame, $state)) {
				$expressions[] = $object;
			}
		}

		$ids = [];
		foreach ($expressions as $expr) {
			$ids += Values::of($expr, $frame, $state, $this);
		}

		return Values::reachable($ids, $state);
	}

	/**
	 * A property store the core keeps: into a declared property of an object it follows the fields of.
	 */
	private function keepsField(PropertyFetch $target, Frame $frame, PathState $state): bool
	{
		$objects = Values::of($target->var, $frame, $state, $this);
		if ($objects === []) {
			return false;
		}

		foreach ($objects as $object => $_) {
			if (!ValueId::isAllocation($object)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * An element store the core keeps (an array in a field of an object it follows), or a component container's
	 * offsetSet(), which attaches what it is given.
	 */
	private function keepsElement(Expr $target, Frame $frame, PathState $state): bool
	{
		if ($this->isContainerOffset($target, $frame, $state)) {
			return true;
		}

		$root = $target;
		while ($root instanceof ArrayDimFetch) {
			$root = $root->var;
		}

		return $root instanceof PropertyFetch && $root->name instanceof Identifier && $this->keepsField(
			$root,
			$frame,
			$state,
		);
	}

	private function isContainerOffset(Expr $target, Frame $frame, PathState $state): bool
	{
		if (!$target instanceof ArrayDimFetch || $target->var instanceof ArrayDimFetch) {
			return false;
		}

		$class = $this->classOf($target->var, $frame, $state);
		if ($class === null || !$class->is(ModelContainer::class)) {
			return false;
		}

		$offsetSet = $this->calls->nativeMethodOn($class, 'offsetSet');

		return $offsetSet !== null && AttachmentTransitions::isComponentModelMethod($offsetSet);
	}

	/**
	 * The class of an object the trace names: the traced object or an allocation, one class on every path.
	 */
	private function classOf(Expr $expr, Frame $frame, PathState $state): ?ClassReflection
	{
		$class = null;
		foreach (Values::of($expr, $frame, $state, $this) as $object => $_) {
			$name = $object === ValueId::ENTRY
				? $frame->getEntryClass()->getName()
				: (ValueId::isAllocation($object) ? ValueId::allocatedClass($object) : null);
			if ($name === null || ($class !== null && $class !== $name)) {
				return null;
			}

			$class = $name;
		}

		return $class !== null && $this->reflectionProvider->hasClass($class)
			? $this->reflectionProvider->getClass($class)
			: null;
	}

	private function keepsArguments(FuncCall $call): bool
	{
		if (!$call->name instanceof Name || $call->isPartialFunctionApplication()) {
			return false;
		}

		$candidates = [];
		$namespaced = $call->name->getAttribute('namespacedName');
		if ($namespaced instanceof Name) {
			$candidates[] = new FullyQualified($namespaced->toString());
		}

		$candidates[] = new FullyQualified($call->name->toString());
		foreach ($candidates as $candidate) {
			if ($this->reflectionProvider->hasFunction($candidate, null)) {
				$function = $this->reflectionProvider->getFunction($candidate, null);

				return $function->isBuiltin()
					&& !in_array(strtolower($function->getName()), self::READING_FUNCTIONS, true)
					&& !in_array(strtolower($function->getName()), self::INVOKING_FUNCTIONS, true);
			}
		}

		return false;
	}

	/**
	 * A property no declaration names, on an object the trace follows: a magic method runs with the object as $this.
	 *
	 * @param PropertyFetch|Expr\NullsafePropertyFetch $fetch
	 */
	private function mayRunMagic(Expr $object, Expr $fetch, Frame $frame, PathState $state): bool
	{
		$ids = Values::of($object, $frame, $state, $this);
		if (!self::followsAny($ids, $state)) {
			return false;
		}

		if (!$fetch->name instanceof Identifier) {
			return true;
		}

		foreach ($ids as $id => $_) {
			$class = $id === ValueId::ENTRY
				? $frame->getEntryClass()
				: (ValueId::isAllocation($id) && $this->reflectionProvider->hasClass(ValueId::allocatedClass($id))
					? $this->reflectionProvider->getClass(ValueId::allocatedClass($id))
					: null);
			if ($class === null || self::runsMagic($class, $fetch->name->toString())) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A class with a magic accessor and no property of that name in its hierarchy.
	 */
	private static function runsMagic(ClassReflection $classReflection, string $property): bool
	{
		$class = $classReflection->getNativeReflection();
		if (!$class->hasMethod('__get') && !$class->hasMethod('__set')) {
			return false;
		}

		for ($declaring = $class; $declaring !== false; $declaring = $declaring->getParentClass()) {
			if ($declaring->hasProperty($property)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param array<string, true> $ids
	 */
	private static function followsAny(array $ids, PathState $state): bool
	{
		$domain = self::domain($state);
		foreach (Values::reachable($ids, $state) as $id => $_) {
			if ($domain->attachment($id) !== null) {
				return true;
			}
		}

		return false;
	}

	private function weakenedAll(
		AttachmentTraceState $domain,
		Expr $subject,
		Frame $frame,
		PathState $state,
		int $with
	): AttachmentTraceState
	{
		$objects = Values::of($subject, $frame, $state, $this);
		$exact = $this->exactOf($subject, $frame, $state, $domain);
		if ($exact !== null) {
			$objects[$exact] = true;
		}

		foreach ($objects as $object => $_) {
			$domain = $domain->withAdded($object, $with);
		}

		return $domain;
	}

	/**
	 * An attach or a detach of what an expression evaluates to: certain for the one object it is on every path,
	 * possible for each object it may be.
	 */
	private function attached(
		AttachmentTraceState $domain,
		Expr $subject,
		Frame $frame,
		PathState $state,
		int $attachment
	): AttachmentTraceState
	{
		$exact = $this->exactOf($subject, $frame, $state, $domain);
		if ($exact !== null) {
			return $domain->withMoved(
				$exact,
				$attachment === AttachmentTraceState::DETACHED
					? $attachment | $this->leftByListeners($exact, $domain)
					: $attachment,
			);
		}

		foreach (Values::of($subject, $frame, $state, $this) as $object => $_) {
			$domain = $domain->withAdded($object, $attachment);
		}

		return $domain;
	}

	public function allocation(
		New_ $call,
		ClassReflection $class,
		string $id,
		Frame $frame,
		PathState $state
	): ?PathState
	{
		if (!$class->is(IComponent::class)) {
			// An object without a constructor costs nothing to follow, and a component stored into it stays in sight.
			return $class->getNativeReflection()->getConstructor() === null ? $state : null;
		}

		$this->tree->getMultipliers()->created($call, $id, $frame);

		return ComponentTreeModel::allocated($class, $id, $state->withDomain(self::domain($state)->withAllocated($id)));
	}

	public function magicAccessor(ClassReflection $class, string $property, bool $write): ?string
	{
		return $write ? MagicProperties::setter($class, $property) : MagicProperties::getter($class, $property);
	}

	public function beforeCall(CallLike $call, Frame $frame, PathState $state): PathState
	{
		$accessor = ($call instanceof MethodCall || $call instanceof NullsafeMethodCall)
			&& $call->name instanceof Identifier
			&& isset(ParentAccessors::methodNames()[$call->name->toString()]);
		if (
			$accessor
			&& !$call->isPartialFunctionApplication()
			&& $frame->getCallSite() === ''
			&& $frame->getFile() === $this->entryFile
			&& $frame->getNode()->getStartFilePos() === $this->entryPosition
		) {
			$this->judge($call, $frame, $state);
		}

		if ($accessor) {
			return $state;
		}

		$this->observeOverriddenRead($call, $frame, $state);
		$detach = $this->detachOf($call);
		if ($detach !== null) {
			$objects = $this->detached($detach[2], $detach[3], $frame, $state);
			$domain = self::domain($state);

			return $state->withDomain(
				$call->getArgs()[0]->value === $detach[0]
					? $domain->withListenersRunning($objects)
					: $domain->withListenersRun($objects),
			);
		}

		$domain = self::domain($state);
		$changed = $domain;
		$escaped = [];
		foreach ($domain->objects() as $object => $attachment) {
			if (($attachment & AttachmentTraceState::ESCAPED) !== 0) {
				$changed = $changed->withAdded($object, AttachmentTraceState::UNKNOWN);
				$escaped[$object] = true;
			}
		}

		// Code holding an escaped child or container may detach the child a guard proved.
		$tree = $changed->getComponentTree();
		$guarded = $tree->withGuardsOfWeakened($escaped);
		foreach ($tree->parents() as $parent) {
			if (in_array(ComponentTreeState::ESCAPED, $tree->openReasons($parent), true)) {
				$guarded = $guarded->withGuardsWeakened($parent);
			}
		}

		$changed = $guarded === $tree ? $changed : $changed->withComponentTree($guarded);

		return $changed === $domain ? $state : $state->withDomain($changed);
	}

	/**
	 * @param array<string, true> $objects
	 */
	private function guardsWeakened(array $objects, PathState $state): PathState
	{
		$domain = self::domain($state);
		$tree = $domain->getComponentTree();
		$weakened = $tree->withGuardsOfWeakened($objects);

		return $weakened === $tree ? $state : $state->withDomain($domain->withComponentTree($weakened));
	}

	/**
	 * What a guard on a component's parent proves on its outcome (`$form->getParent() === $c`, `instanceof`, `lookup()`
	 * compared or tested), then what a check of a child by name proves; null where the tree holds it there for certain.
	 */
	public function assume(Expr $condition, bool $outcome, Frame $frame, PathState $state): ?PathState
	{
		$assumed = $this->assumed($condition, $outcome, $frame, $state);
		if ($this->isEntry($frame)) {
			$key = RefusedArms::key($condition);
			$counts = $this->outcomes[$key] ?? [0, 0, 0, 0];
			$at = $outcome ? 0 : 2;
			$counts[$at]++;
			if ($assumed === null) {
				$counts[$at + 1]++;
			}

			$this->outcomes[$key] = $counts;
		}

		return $assumed;
	}

	private function assumed(Expr $condition, bool $outcome, Frame $frame, PathState $state): ?PathState
	{
		$guard = self::parentGuard($condition, $outcome);
		if ($guard === null) {
			return $this->tree->assumed($condition, $outcome, $frame, $state, $this);
		}

		[$child, $kind, $other] = $guard;
		$children = Values::of($child, $frame, $state, $this);
		unset($children[ValueId::UNKNOWN]);
		if ($children === []) {
			return $state;
		}

		$tree = ComponentTreeModel::tree($state);
		if ($kind === self::UNDER) {
			assert($other instanceof Expr);
			$parents = Values::of($other, $frame, $state, $this);
			$parent = count($parents) === 1 ? array_key_first($parents) : null;

			return $parent === null || !$tree->tracks($parent)
				? $state
				: ComponentTreeModel::withTree($state, $tree->withGuardedChild($parent, $children));
		}

		if (count($children) !== 1) {
			return $state;
		}

		$object = array_key_first($children);
		if ($kind === self::NOT_UNDER) {
			assert($other instanceof Expr);
			$parents = Values::of($other, $frame, $state, $this);
			$candidates = count($parents) === 1 ? [array_key_first($parents)] : [];
		} else {
			$candidates = $tree->parents();
		}

		foreach ($candidates as $parent) {
			if (is_string($other) && !$this->isOfClass($parent, $other, $frame)) {
				continue;
			}

			$without = $tree->withoutChild($parent, $object);
			if ($without === null) {
				return null;
			}

			$tree = $without;
		}

		return ComponentTreeModel::withTree($state, $tree);
	}

	/**
	 * The component a guard reads the parent of, and what the outcome proves.
	 *
	 * @return array{Expr, self::UNDER|self::NOT_UNDER|self::NO_PARENT, Expr|null}|array{Expr, self::NOT_UNDER_CLASS, string}|null UNDER the
	 *   container the expression is, NOT_UNDER it, NO_PARENT at all, or NOT_UNDER_CLASS a container of the class; null
	 *   for any other condition or an outcome proving nothing
	 */
	private static function parentGuard(Expr $condition, bool $outcome): ?array
	{
		if ($condition instanceof Expr\Instanceof_) {
			$parentOf = self::parentRead($condition->expr);

			return $parentOf !== null && !$outcome && $condition->class instanceof Name
				? [$parentOf, self::NOT_UNDER_CLASS, $condition->class->toString()]
				: null;
		}

		$tested = self::parentRead($condition) ?? self::lookupRead($condition);
		if ($tested !== null) {
			// A parent or an ancestor is an object, so a falsy outcome is null.
			return $outcome ? null : self::noAncestor($condition, $tested);
		}

		if (
			!$condition instanceof Identical
			&& !$condition instanceof NotIdentical
			&& !$condition instanceof Equal
			&& !$condition instanceof NotEqual
		) {
			return null;
		}

		$identity = $condition instanceof Identical || $condition instanceof NotIdentical;
		$same = $condition instanceof Identical || $condition instanceof Equal ? $outcome : !$outcome;
		foreach ([[$condition->left, $condition->right], [$condition->right, $condition->left]] as [$read, $other]) {
			$parentOf = self::parentRead($read);
			$lookedUp = $parentOf === null ? self::lookupRead($read) : null;
			if ($parentOf === null && $lookedUp === null) {
				continue;
			}

			if (self::isNull($other)) {
				return $same ? self::noAncestor($read, $parentOf ?? $lookedUp) : null;
			}

			if ($same) {
				return $identity && $parentOf !== null ? [$parentOf, self::UNDER, $other] : null;
			}

			return $parentOf !== null ? [$parentOf, self::NOT_UNDER, $other] : null;
		}

		return null;
	}

	/**
	 * @return array{Expr, self::NO_PARENT, null}|array{Expr, self::NOT_UNDER_CLASS, string}|null
	 */
	private static function noAncestor(Expr $read, Expr $child): ?array
	{
		if (self::parentRead($read) !== null) {
			return [$child, self::NO_PARENT, null];
		}

		assert($read instanceof MethodCall);
		$class = $read->getArgs()[0]->value;

		return $class instanceof Expr\ClassConstFetch
			&& $class->class instanceof Name
			&& $class->name instanceof Identifier
			&& $class->name->toLowerString() === 'class'
			? [$child, self::NOT_UNDER_CLASS, $class->class->toString()]
			: null;
	}

	/**
	 * The component whose parent `$component->getParent()` reads.
	 */
	private static function parentRead(Expr $expr): ?Expr
	{
		return $expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& $expr->name->toLowerString() === 'getparent'
			&& !$expr->isPartialFunctionApplication()
			&& $expr->getArgs() === []
			? $expr->var
			: null;
	}

	/**
	 * The component whose nearest ancestor of a class `$component->lookup(X::class, false)` reads, starting at its
	 * parent.
	 */
	private static function lookupRead(Expr $expr): ?Expr
	{
		return $expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& $expr->name->toLowerString() === 'lookup'
			&& !$expr->isPartialFunctionApplication()
			&& count($expr->getArgs()) === 2
			&& $expr->getArgs()[0]->name === null
			&& $expr->getArgs()[1]->name === null
			&& !$expr->getArgs()[0]->unpack
			&& $expr->getArgs()[1]->value instanceof ConstFetch
			&& $expr->getArgs()[1]->value->name->toLowerString() === 'false'
			? $expr->var
			: null;
	}

	private function isOfClass(string $id, string $class, Frame $frame): bool
	{
		$lower = strtolower($class);
		$named = $lower === 'self' || $lower === 'static'
			? ($frame->isFree() ? null : $frame->getLexicalClass()->getName())
			: ($this->reflectionProvider->hasClass($class) ? $this->reflectionProvider->getClass(
				$class,
			)->getName() : null);
		$held = $id === ValueId::ENTRY
			? $frame->getEntryClass()
			: (ValueId::isAllocation($id) && $this->reflectionProvider->hasClass(ValueId::allocatedClass($id))
				? $this->reflectionProvider->getClass(ValueId::allocatedClass($id))
				: null);

		return $named !== null && $held !== null && $held->is($named);
	}

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private function judge(Expr $call, Frame $frame, PathState $state): void
	{
		$domain = self::domain($state);
		$position = $call->getEndFilePos();
		$verdict = $this->verdicts[$position] ?? new AttachmentVerdict();
		$exact = $this->exactOf($call->var, $frame, $state, $domain);
		if ($exact !== null) {
			$attachment = $domain->attachment($exact);
			if ($attachment === null || ($attachment & AttachmentTraceState::DETACHED) === 0) {
				$this->verdicts[$position] = $verdict->withPath(AttachmentVerdict::NOT_DETACHED);

				return;
			}

			$reasons = $attachment & (AttachmentTraceState::ATTACHED | AttachmentTraceState::UNKNOWN);
			if ($this->escapesInStatement($call, $exact, $frame, $state)) {
				$reasons |= AttachmentTraceState::UNKNOWN;
			}

			$this->verdicts[$position] = $verdict->withPath($reasons === 0 ? AttachmentVerdict::DETACHED : $reasons);

			return;
		}

		foreach (Values::of($call->var, $frame, $state, $this) as $object => $_) {
			$attachment = $domain->attachment($object);
			if ($attachment !== null && ($attachment & AttachmentTraceState::DETACHED) !== 0) {
				$this->verdicts[$position] = $verdict->withPath(
					AttachmentVerdict::OTHER | ($attachment & (AttachmentTraceState::ATTACHED | AttachmentTraceState::UNKNOWN)),
				);

				return;
			}
		}

		$this->verdicts[$position] = $verdict->withPath(AttachmentVerdict::NOT_DETACHED);
	}

	/**
	 * The statement holding the call lets the receiver out of sight before code it calls may run.
	 */
	private function escapesInStatement(Expr $call, string $object, Frame $frame, PathState $state): bool
	{
		$stmt = $this->callStatements[$call->getStartFilePos()] ?? null;
		if ($stmt === null) {
			return true; // @codeCoverageIgnore every call of the traced body has its statement mapped
		}

		$mentions = $this->mentions($stmt);

		return $mentions->calls() && isset($this->escaping($mentions, $frame, $state)[$object]);
	}

	private function mentions(Stmt $stmt): StatementMentions
	{
		return $this->mentions[spl_object_id($stmt)] ??= StatementMentions::of($stmt);
	}

	public function skipsCall(ReflectionMethod $target, Frame $frame): bool
	{
		return false;
	}

	/**
	 * nette/forms is the tree's tested model here too, on an object of a class overriding none of its methods.
	 */
	public function models(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return $this->nette->models($target)
			|| ComponentTree::operation($target) !== null
			|| (
				FormFactories::claims($target)
				&& !FormFactories::overridesPackage($this->overrides->canonical($receiver)->getNativeReflection())
				&& !$this->overrides->mayOverridePackage($receiver, $frame)
			);
	}

	public function boundaryCall(ReflectionMethod $target, $call, Frame $frame, PathState $state): ?array
	{
		if (AttachmentTransitions::monitors($target) && !$call->isPartialFunctionApplication()) {
			return [Flow::NEXT, $this->monitored($call, $frame, $state)];
		}

		$this->observeRead($target, $call, $frame, $state);
		$changed = $this->unsetDetached(
			$target,
			$call,
			$frame,
			$this->receiverReturned($target, $call, $frame, $this->transition($target, $call, $frame, $state)),
		);
		if (FormFactories::claims($target) || FormFactories::addsComponent($target)) {
			$result = $this->tree->boundaryCall($target, $call, $frame, $changed, $this);
			if ($result === null) {
				return $changed === $state ? null : [Flow::NEXT, $changed];
			}

			return [$result[0], $this->createdAttached($target, $call, $frame, $result[1])];
		}

		$operation = ComponentTree::operation($target);
		if ($operation !== null) {
			$result = $this->tree->boundaryCall(
				$target,
				$call,
				$frame,
				in_array($operation[0], [ComponentTree::READ, ComponentTree::EXISTS], true)
					? $this->readChildAttached($call, $frame, $changed)
					: $changed,
				$this,
			);
			if ($result === null) {
				return $changed === $state ? null : [Flow::NEXT, $changed];
			}

			if (
				!in_array($operation[0], [ComponentTree::REMOVE, ComponentTree::UNSET], true)
				|| !$this->mayBePutBack($target, $call, $frame, $state)
			) {
				return $result;
			}

			$putBack = ComponentTreeModel::tree($state)->joinedWith(ComponentTreeModel::tree($result[1]), '');
			assert($putBack instanceof ComponentTreeState);

			return [$result[0], ComponentTreeModel::withTree($result[1], $putBack)];
		}

		$result = $this->nette->boundaryCall($target, $call, $changed);
		if ($result !== null && $result[0] !== Flow::NEXT) {
			return isset($result[2]) ? [$result[0], $changed, $changed] : [$result[0], $changed];
		}

		if ($changed === $state) {
			return null;
		}

		$returnType = $target->getReturnType();

		return [
			$returnType instanceof ReflectionNamedType && $returnType->getName() === 'never' ? Flow::THROW : Flow::NEXT,
			$changed,
		];
	}

	public function undeclaredCall(ClassReflection $receiver, $call, Frame $frame, PathState $state): ?array
	{
		return null;
	}

	/**
	 * A control or container a nette/forms factory creates is attached to the container it is added to.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function createdAttached(ReflectionMethod $target, $call, Frame $frame, PathState $state): PathState
	{
		if (FormFactories::factory($target) === null) {
			return $state;
		}

		$domain = self::domain($state);
		foreach ($state->local($frame->activation(), ValueId::result($call)) as $object => $_) {
			if ($domain->attachment($object) === null) {
				$domain = $domain->withAllocated($object)->withAttachment($object, AttachmentTraceState::ATTACHED);
			}
		}

		return $state->withDomain($domain);
	}

	/**
	 * What each read of a named child in the traced body itself finds, joined over the paths reaching it.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function observeRead(ReflectionMethod $target, $call, Frame $frame, PathState $state): void
	{
		if (
			$frame->getCallSite() !== ''
			|| $frame->getFile() !== $this->entryFile
			|| $frame->getNode()->getStartFilePos() !== $this->entryPosition
		) {
			return;
		}

		$read = $this->tree->readPresence($target, $call, $frame, $state, $this);
		if ($read === null || $call instanceof StaticCall) {
			return;
		}

		[$presence, $reasons, $onThis, $name, $creates, $changed] = $read;
		$key = AttachmentTrace::readKey($call->var, $name);
		$known = $this->reads[$key] ?? null;
		if ($known !== null) {
			$presence = $known[0] === Certainty::UNKNOWN || $presence === Certainty::UNKNOWN
				? Certainty::UNKNOWN
				: ($known[0] === $presence ? $presence : Certainty::MAYBE);
			foreach ($known[1] as $reason) {
				if (!in_array($reason, $reasons, true)) {
					$reasons[] = $reason;
				}
			}

			$onThis = $onThis && $known[2];
			$creates = $creates === null || $known[3] === null ? null : $creates && $known[3];
			$changed = $changed || $known[4];
		}

		$this->reads[$key] = [$presence, $reasons, $onThis, $creates, $changed];
	}

	/**
	 * The same for a read through an override of the component model's: what the model's own read would find.
	 */
	private function observeOverriddenRead(CallLike $call, Frame $frame, PathState $state): void
	{
		if (
			!($call instanceof MethodCall || $call instanceof NullsafeMethodCall)
			|| !$call->name instanceof Identifier
			|| $call->name->toLowerString() !== 'offsetget'
			|| $frame->getCallSite() !== ''
		) {
			return;
		}

		$class = $this->classOf($call->var, $frame, $state);
		$overridden = $class === null ? null : AttachmentTransitions::overriddenRead($class, 'offsetGet');
		if ($overridden !== null) {
			$this->observeRead($overridden, $call, $frame, $state);
		}
	}

	/**
	 * addComponent() and setParent() return the component they are called on.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function receiverReturned(ReflectionMethod $target, $call, Frame $frame, PathState $state): PathState
	{
		$transition = $call->isPartialFunctionApplication() ? null : AttachmentTransitions::of($target);
		if (
			$transition === null
			|| !in_array(
				$transition[0],
				[AttachmentTransitions::ATTACHES_ARGUMENT, AttachmentTransitions::SETS_PARENT],
				true,
			)
		) {
			return $state;
		}

		$receiver = self::receiver($call);
		$held = Values::of($receiver, $frame, $state, $this);
		if ($held === []) {
			return $state;
		}

		$result = ValueId::result($call);
		$domain = self::domain($state);

		return $state->withLocal($frame->activation(), $result, $held)->withDomain(
			$domain->withExact(
				$frame->activation(),
				$result,
				$this->exactOf($receiver, $frame, $state, $domain) ?? AttachmentTraceState::NOT_EXACT,
			),
		);
	}

	/**
	 * offsetUnset() removes the child it reads, which removeComponent() detaches: certainly where it is the one object
	 * the one receiver held on every path.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function unsetDetached(ReflectionMethod $target, $call, Frame $frame, PathState $state): PathState
	{
		$removed = $this->tree->unsetChildren($target, $call, $frame, $state, $this);
		if ($removed === null || $removed[0] === []) {
			return $state;
		}

		[$objects, $certain] = $removed;
		$domain = self::domain($state);
		if ($certain && !$call instanceof StaticCall && $this->exactOf($call->var, $frame, $state, $domain) !== null) {
			return $state->withDomain($this->detachedExactly($domain, array_key_first($objects)));
		}

		foreach ($objects as $object => $_) {
			$domain = $domain->withAdded($object, AttachmentTraceState::DETACHED);
		}

		return $state->withDomain($domain);
	}

	private function detachedExactly(AttachmentTraceState $domain, string $object): AttachmentTraceState
	{
		return $domain->withMoved(
			$object,
			AttachmentTraceState::DETACHED | $this->leftByListeners($object, $domain),
		);
	}

	private function leftByListeners(string $object, AttachmentTraceState $domain): int
	{
		$listeners = $domain->hasListeners() ? self::listenersOf([$object => true], $domain) : [];
		if ($listeners === []) {
			return 0;
		}

		return $domain->leftByListeners($object)
			| (isset($listeners[ValueId::UNKNOWN]) ? AttachmentTraceState::UNKNOWN : 0);
	}

	/**
	 * The listeners of a detach may have put a component it removes back into a container.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function mayBePutBack(ReflectionMethod $target, $call, Frame $frame, PathState $state): bool
	{
		$domain = self::domain($state);
		if (!$domain->hasListeners()) {
			return false;
		}

		foreach ($this->detached($target, $call, $frame, $state) as $object => $_) {
			if ($this->leftByListeners($object, $domain) !== 0) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The detached listeners of the components and of everything the tree holds below them.
	 *
	 * @param array<string, true> $objects
	 * @return array<string, true>
	 */
	private static function listenersOf(array $objects, AttachmentTraceState $domain): array
	{
		$tree = $domain->getComponentTree();
		$listeners = [];
		$seen = [];
		while ($objects !== []) {
			$object = array_key_first($objects);
			unset($objects[$object]);
			if (isset($seen[$object])) {
				continue;
			}

			$seen[$object] = true;
			$listeners += $domain->listeners($object);
			foreach ($tree->children($object) as [1 => $held]) {
				$objects += $held;
			}
		}

		return $listeners;
	}

	/**
	 * The components a call may detach from their parent.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array<string, true>
	 */
	private function detached(ReflectionMethod $target, $call, Frame $frame, PathState $state): array
	{
		$transition = AttachmentTransitions::of($target);
		$moved = null;
		if ($transition !== null && $transition[0] === AttachmentTransitions::DETACHES_ARGUMENT) {
			$argument = self::argument($call, 0, 'component');
			$moved = $argument === null ? null : $argument->value;
		} elseif ($transition !== null && $transition[0] === AttachmentTransitions::SETS_PARENT) {
			$parent = self::argument($call, 0, 'parent');
			$moved = $parent !== null && self::isNull($parent->value) ? self::receiver($call) : null;
		}

		return $moved === null
			? $this->tree->unsetChildren($target, $call, $frame, $state, $this)[0] ?? []
			: Values::of($moved, $frame, $state, $this);
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private static function receiver($call): Expr
	{
		return $call instanceof StaticCall ? new Variable('this') : $call->var;
	}

	/**
	 * The calls standing for what the component model runs before it detaches a component: one the detach begins at, and
	 * one handed the listeners, each of which the core runs as an arm the path may skip.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return list<array{0: Expr, 1: string, 2: list<Expr>}>
	 */
	private function listening(ReflectionMethod $target, $call, Frame $frame, PathState $state): array
	{
		$domain = self::domain($state);
		if (
			!$domain->hasListeners()
			|| $call->isPartialFunctionApplication()
			|| self::listenersOf($this->detached($target, $call, $frame, $state), $domain) === []
		) {
			return [];
		}

		$id = spl_object_id($call);
		if (!isset($this->detaches[$id])) {
			$begin = new PropertyFetch(new Variable("\0detaching"), 'begin', $call->getAttributes());
			$listeners = new PropertyFetch(new Variable("\0detaching"), 'listeners', $call->getAttributes());
			$this->detaches[$id] = [$begin, $listeners, $target, $call];
			$this->detaching[spl_object_id($begin)] = $id;
			$this->detaching[spl_object_id($listeners)] = $id;
		}

		[$begin, $listeners] = $this->detaches[$id];
		$receiver = self::receiver($call);

		return [[$receiver, 'getName', [$begin]], [$receiver, 'getParent', [$listeners]]];
	}

	/**
	 * The detach a call of listening() belongs to.
	 *
	 * @return array{PropertyFetch, PropertyFetch, ReflectionMethod, MethodCall|NullsafeMethodCall|StaticCall}|null
	 */
	private function detachOf(CallLike $call): ?array
	{
		$first = $this->detaching === [] || $call->isPartialFunctionApplication() ? null : ($call->getArgs()[0] ?? null);
		$detach = $first === null ? null : ($this->detaching[spl_object_id($first->value)] ?? null);

		return $detach === null ? null : $this->detaches[$detach];
	}

	/**
	 * What a component keeps to run before it is detached (monitor()'s third argument): the callables the trace can read,
	 * an unknown one for any other.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function monitored($call, Frame $frame, PathState $state): PathState
	{
		$listener = self::argument($call, 2, 'detached');
		if ($listener === null) {
			foreach ($call->getArgs() as $arg) {
				$listener = $arg->unpack ? $arg : $listener;
			}
		}

		if ($listener === null || self::isNull($listener->value)) {
			return $state;
		}

		$callables = [];
		foreach ($listener->unpack ? [] : Values::of($listener->value, $frame, $state, $this) as $id => $_) {
			$unread = ValueId::isCallable($id) && $state->field($id, Values::READABLE) === [];
			$callables[$unread ? ValueId::UNKNOWN : $id] = true;
		}

		$domain = self::domain($state);
		foreach (Values::of(self::receiver($call), $frame, $state, $this) as $object => $_) {
			$domain = $domain->withListeners($object, $callables === [] ? [ValueId::UNKNOWN => true] : $callables);
		}

		return $state->withDomain($domain);
	}

	/**
	 * What a lazy read returns is attached to the container reading it: the component model adds a component its
	 * factory returns without a parent.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function readChildAttached($call, Frame $frame, PathState $state): PathState
	{
		$returned = $state->local($frame->activation(), ValueId::result($call));
		$domain = self::domain($state);
		$changed = $domain;
		foreach ($returned as $object => $_) {
			$held = $changed->attachment($object);
			if ($held !== null) {
				$changed = count($returned) === 1
					? $changed->withMoved($object, AttachmentTraceState::ATTACHED)
					: $changed->withAdded($object, AttachmentTraceState::ATTACHED);
			}
		}

		return $changed === $domain ? $state : $state->withDomain($changed);
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function transition(ReflectionMethod $target, $call, Frame $frame, PathState $state): PathState
	{
		if ($call->isPartialFunctionApplication()) {
			return $state;
		}

		$transition = AttachmentTransitions::of($target);
		if ($transition === null) {
			return $state;
		}

		$receiver = self::receiver($call);
		[$kind, $subject] = $transition;
		$moved = $subject === null ? $receiver : self::argument($call, $subject[0], $subject[1]);
		if ($kind !== AttachmentTransitions::CREATES_CHILD && $moved !== null) {
			$state = $this->guardsWeakened(
				Values::of($moved instanceof Arg ? $moved->value : $moved, $frame, $state, $this),
				$state,
			);
		}

		$domain = self::domain($state);
		if ($kind === AttachmentTransitions::CREATES_CHILD) {
			foreach (Values::of($receiver, $frame, $state, $this) as $id => $_) {
				if (ComponentTreeModel::tree($state)->tracks($id)) {
					return $state;
				}
			}

			$class = $this->classOf($receiver, $frame, $state);

			return $class !== null && AttachmentTransitions::declaresFactory($class)
				? $state->withDomain(
					$this->weakenedAll($domain, $receiver, $frame, $state, AttachmentTraceState::UNKNOWN),
				)
				: $state;
		}

		$argument = $subject === null ? null : self::argument($call, $subject[0], $subject[1]);
		if ($subject !== null && $argument === null) {
			return $state;
		}

		if ($kind === AttachmentTransitions::ATTACHES_ARGUMENT) {
			assert($argument !== null);

			return $state->withDomain(
				$this->attached($domain, $argument->value, $frame, $state, AttachmentTraceState::ATTACHED),
			);
		}

		if ($kind === AttachmentTransitions::DETACHES_ARGUMENT) {
			assert($argument !== null);

			return $state->withDomain(
				$this->attached($domain, $argument->value, $frame, $state, AttachmentTraceState::DETACHED),
			);
		}

		$parent = self::argument($call, 0, 'parent');
		if ($parent === null) {
			return $state;
		}

		if (self::isNull($parent->value)) {
			return $state->withDomain(
				$this->attached($domain, $receiver, $frame, $state, AttachmentTraceState::DETACHED),
			);
		}

		$attachment = $this->exactOf($parent->value, $frame, $state, $domain) !== null
			? AttachmentTraceState::ATTACHED
			: AttachmentTraceState::ATTACHED | AttachmentTraceState::DETACHED;
		$exact = $this->exactOf($receiver, $frame, $state, $domain);
		if ($exact !== null && $domain->attachment($exact) !== null) {
			return $state->withDomain($domain->withMoved($exact, $attachment));
		}

		return $state->withDomain($this->attached($domain, $receiver, $frame, $state, $attachment));
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private static function argument($call, int $position, string $name): ?Arg
	{
		$index = 0;
		foreach ($call->getArgs() as $arg) {
			if ($arg->unpack) {
				return null;
			}

			if ($arg->name !== null) {
				if ($arg->name->toString() === $name) {
					return $arg;
				}

				continue;
			}

			if ($index === $position) {
				return $arg;
			}

			$index++;
		}

		return null;
	}

	private static function isNull(Expr $expr): bool
	{
		return $expr instanceof ConstFetch && strtolower($expr->name->toString()) === 'null';
	}

	public function terminates(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return $this->nette->terminates($receiver, $target);
	}

	public function mayTerminate(string $methodName): bool
	{
		return $this->nette->mayTerminate($methodName);
	}

	public function condition(Expr $condition, Frame $frame, PathState $state): ?bool
	{
		if (
			$condition instanceof Identical
			|| $condition instanceof NotIdentical
			|| $condition instanceof Equal
			|| $condition instanceof NotEqual
		) {
			$subject = self::isNull($condition->right)
				? $condition->left
				: (self::isNull($condition->left) ? $condition->right : null);
			if ($subject !== null && $this->exactOf($subject, $frame, $state) !== null) {
				return $condition instanceof NotIdentical || $condition instanceof NotEqual;
			}
		}

		return $this->nette->condition($condition, $state);
	}

	public function handsOver(CallLike $call, Frame $frame, PathState $state): bool
	{
		$handed = [];
		if ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) {
			$handed[] = $call->var;
		} elseif (($call instanceof StaticCall || $call instanceof New_) && $call->class instanceof Expr) {
			$handed[] = $call->class;
		} elseif ($call instanceof FuncCall && $call->name instanceof Expr) {
			$handed[] = $call->name;
		}

		if (!$call->isPartialFunctionApplication()) {
			foreach ($call->getArgs() as $arg) {
				$handed[] = $arg->value;
			}
		}

		$ids = [];
		foreach ($handed as $expr) {
			$ids += Values::of($expr, $frame, $state, $this);
		}

		// Code given a container or a child a guard proved may detach the child.
		return self::followsAny($ids, $state)
			|| ComponentTreeModel::tree($state)->guards(Values::reachable($ids, $state));
	}

	public function value(Expr $expr, Frame $frame, PathState $state, ?string $assignedTo): array
	{
		$detach = $expr instanceof PropertyFetch ? $this->detaching[spl_object_id($expr)] ?? null : null;
		if ($detach !== null) {
			[$begin, , $target, $call] = $this->detaches[$detach];
			$listeners = $expr === $begin
				? []
				: self::listenersOf($this->detached($target, $call, $frame, $state), self::domain($state));
			unset($listeners[ValueId::UNKNOWN]);

			return $listeners;
		}

		return $this->tree->childValue($expr, $frame, $state, $this) ?? [];
	}

	public function iterated(Expr $expr, Frame $frame, PathState $state): array
	{
		return $this->tree->iteratedChildren($expr, $frame, $state, $this);
	}

	public function iteratedItems(Expr $expr, Frame $frame): ?array
	{
		return $this->tree->iteratedItems($expr, $frame);
	}

	public function escaped(array $ids, Frame $frame, PathState $state): PathState
	{
		$state = ComponentTreeModel::opened($ids, $state);
		$domain = self::domain($state);
		foreach (Values::reachable($ids, $state) as $object => $_) {
			$domain = $domain->withAdded($object, AttachmentTraceState::UNKNOWN | AttachmentTraceState::ESCAPED);
		}

		return $state->withDomain($domain);
	}

	public function exposed(array $ids, Stmt $stmt, Frame $frame, PathState $state): PathState
	{
		return $this->escaped($ids, $frame, $state);
	}

	public function callsBack(ReflectionMethod $target, $call, Frame $frame, PathState $state): array
	{
		return [
			...$this->tree->callsBack($target, $call, $frame, $state, $this),
			...$this->listening($target, $call, $frame, $state),
		];
	}

	public function holdsFields(string $id): bool
	{
		return ComponentTreeModel::holdsFields($id);
	}

	public function opaqueCall(OpaqueCall $call, Frame $frame, PathState $state): PathState
	{
		$ids = [];
		foreach ($call->getHanded() as $expr) {
			$ids += Values::of($expr, $frame, $state, $this);
		}

		$state = ComponentTreeModel::opened($ids, $state);
		$domain = self::domain($state);
		foreach ($call->getHanded() as $expr) {
			if ($call->getReason() === OpaqueCall::UNBOUND && $expr instanceof Variable && is_string($expr->name)) {
				$domain = $domain->withPoisoned($frame->activation(), $expr->name);
			}
		}

		foreach (Values::reachable($ids, $state) as $object => $_) {
			$domain = $domain->withAdded($object, AttachmentTraceState::UNKNOWN | AttachmentTraceState::ESCAPED);
		}

		return $state->withDomain($domain);
	}

	public function receiverClass(Expr $receiver, Frame $frame): ?ClassReflection
	{
		if (
			$receiver instanceof PropertyFetch
			&& $receiver->var instanceof Variable
			&& $receiver->var->name === 'this'
			&& $receiver->name instanceof Identifier
			&& !$frame->isFree()
		) {
			$class = $frame->getLexicalClass();
			$name = $receiver->name->toString();

			return $class->hasNativeProperty($name)
				? $this->singleClass($class->getNativeProperty($name)->getReadableType()->getObjectClassNames())
				: null;
		}

		if (!$receiver instanceof Variable || !is_string($receiver->name)) {
			return null;
		}

		foreach ($frame->getNode()->getParams() as $param) {
			if (!$param->var instanceof Variable || $param->var->name !== $receiver->name || $param->byRef) {
				continue;
			}

			$type = $param->type instanceof NullableType ? $param->type->type : $param->type;

			return $type instanceof Name ? $this->singleClass([$type->toString()]) : null;
		}

		return null;
	}

	/**
	 * @param list<string> $names
	 */
	private function singleClass(array $names): ?ClassReflection
	{
		return count($names) === 1 && $this->reflectionProvider->hasClass($names[0])
			? $this->reflectionProvider->getClass($names[0])
			: null;
	}

	public function eventHandlers($call, ClassReflection $receiver, Frame $frame): ?array
	{
		return null;
	}

	public function replaces(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return false;
	}

	public function mayOverride(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return $this->overrides->mayOverride($target, $receiver, $frame);
	}

	private static function domain(PathState $state): AttachmentTraceState
	{
		$domain = $state->getDomain();
		assert($domain instanceof AttachmentTraceState);

		return $domain;
	}

	/**
	 * @param list<Stmt> $stmts
	 */
	public function unreachable(array $stmts, Frame $frame, PathState $state): PathState
	{
		return $state;
	}

}
