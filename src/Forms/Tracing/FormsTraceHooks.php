<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use Kdyby\Replicator\Container as KdybyReplicatorContainer;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Container;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\Button;
use Nette\Forms\Controls\ChoiceControl;
use Nette\Forms\Controls\CsrfProtection;
use Nette\Forms\Controls\MultiChoiceControl;
use Nette\Forms\Form;
use Nette\Forms\FormRenderer;
use Nette\Forms\Rendering\DefaultFormRenderer;
use Nette\NotImplementedException;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Cache\ExpressionDependencies;
use OriPhpstan\Nette\Forms\Catalog\BuiltInModifiers;
use OriPhpstan\Nette\Forms\Catalog\ChoiceKeys;
use OriPhpstan\Nette\Forms\Catalog\ChoiceModel;
use OriPhpstan\Nette\Forms\Catalog\ComponentClassName;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\NetteTracing\ClosureFromCallable;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentAdds;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTree;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeModel;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeTraceHooks;
use OriPhpstan\Nette\NetteTracing\HierarchyOverrides;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Nette\Support\NetteInstalledVersions;
use OriPhpstan\Trace\Compose\BudgetListener;
use OriPhpstan\Trace\Compose\ExpressionTypes;
use OriPhpstan\Trace\Compose\Flow;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\OpaqueCall;
use OriPhpstan\Trace\Compose\PathState;
use OriPhpstan\Trace\Compose\TerminatingOperations;
use OriPhpstan\Trace\Compose\TraceHooks;
use OriPhpstan\Trace\Compose\ValueId;
use OriPhpstan\Trace\Compose\Values;
use OriPhpstan\Trace\Dispatch\DeclarationMemo;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use ReflectionMethod;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function explode;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function max;
use function sha1;
use function strlen;
use function strncmp;
use function strtolower;
use function substr;
use function version_compare;

/**
 * The forms domain over the component tree's hooks: the tree adds, removes and reads the children, and the modelled
 * calls a first-party body makes on a control or container change its record (FieldRecord).
 */
final class FormsTraceHooks implements TraceHooks, BudgetListener, TerminatingOperations
{

	/** What a partial application (`$this->saved(1, ?)`) appended to an event adds to the handler's name. */
	public const PARTIALLY_APPLIED = '(?)';

	public const RULES_PREFIX = 'rules:';

	private const REPLICATOR_CLICKS = [
		'addremoveonclick' => true,
		'addcreateonclick' => true,
	];

	private const RULES_RETURNING = [
		'addcondition' => 1,
		'addconditionon' => 1,
		'elsecondition' => 0,
		'endcondition' => -1,
		'getrules' => 0,
		'addrule' => 0,
		'addfilter' => 0,
		'setrequired' => 0,
		'toggle' => 0,
	];

	private const FILLED_RULE = ':filled';

	private const PROPERTIES_READ = 'oriNettePropertiesRead';

	private const VALUE_READS = [
		'Nette\\Forms\\Container::getvalues',
		'Nette\\Forms\\Container::getuntrustedvalues',
		'Nette\\Forms\\Container::getunsafevalues',
	];

	private ComponentTreeTraceHooks $tree;

	private ComponentAdds $adds;

	private CatalogContainerFactories $factories;

	private ReflectionProvider $reflectionProvider;

	private ControlAnnotationValueTypeReader $catalog;

	private LiteralTypes $literals;

	private ?HierarchyOverrides $overrides;

	/** @var array<string, non-empty-list<array{Expr, ClassReflection, string, ClassReflection, string|null}>> */
	private array $rowFactories = [];

	/** @var array{string, int}|null */
	private ?array $probe;

	private ?Frame $firing = null;

	/** @var array<string, true> */
	private array $registering = [];

	/** @var list<array{FormsTraceState, array<string, true>}> */
	private array $probed = [];

	private ?ExpressionTypes $types;

	private ?VendorBoundary $boundary;

	/** @var list<string> */
	private array $typedFiles = [];

	/** @var array<string, true> */
	private array $attaching = [];

	/** @var array<string, array<string, class-string>> */
	private array $tags = [];

	private bool $keepsHandedResults = false;

	private ?string $spent = null;

	/** @var (callable(string): void)|null */
	private $whenSpent = null;

	public function __construct(
		ReflectionProvider $reflectionProvider,
		NetteModel $nette,
		ControlAnnotationValueTypeReader $catalog,
		?string $probedMethod = null,
		int $probedIndex = 0,
		?ExpressionTypes $types = null,
		?VendorBoundary $boundary = null,
		?ExpressionDependencies $dependencies = null,
		?HierarchyOverrides $overrides = null,
		?MethodSummaries $summaries = null,
		?DeclarationMemo $declarations = null
	)
	{
		$this->types = $boundary === null ? null : $types;
		$this->boundary = $boundary;
		$this->reflectionProvider = $reflectionProvider;
		$this->catalog = $catalog;
		$this->probe = $probedMethod === null ? null : [strtolower($probedMethod), $probedIndex];
		$this->factories = new CatalogContainerFactories($catalog);
		$this->adds = new ComponentAdds();
		$this->tree = new ComponentTreeTraceHooks(
			$reflectionProvider,
			$nette,
			[$this->factories],
			null,
			$declarations,
			$this->types,
			$boundary,
			$overrides,
			$summaries,
			$this->adds,
		);
		$this->literals = new LiteralTypes($reflectionProvider, $dependencies, $overrides);
		$this->overrides = $overrides;
	}

	public function getAdds(): ComponentAdds
	{
		return $this->adds;
	}

	/**
	 * @param callable(string): void $whenSpent
	 */
	public function whenSpent(callable $whenSpent): void
	{
		$this->whenSpent = $whenSpent;
	}

	public function budgetSpent(string $reason): void
	{
		if ($this->spent !== null) {
			return;
		}

		$this->spent = $reason;
		if ($this->whenSpent !== null) {
			($this->whenSpent)($reason);
		}
	}

	public function isSpent(): bool
	{
		return $this->spent !== null;
	}

	/**
	 * The results of the calls the traced body hands on stay in sight to its end.
	 */
	public function keepHandedResults(): void
	{
		$this->keepsHandedResults = true;
	}

	public function keepsHandedResults(): bool
	{
		return $this->keepsHandedResults;
	}

	public function keepProperty(string $name): void
	{
		$this->tree->keepProperty($name);
	}

	/**
	 * The row factories of a replicator added under the name to the parent (one per add the paths may run), or of the
	 * replicator object created with it.
	 *
	 * @return list<array{Expr, ClassReflection, string, ClassReflection, string|null}> each factory with the class it is
	 *     written in, its file, the traced object's class and the row class the `callable(X)` type of the parameter it
	 *     is passed to states
	 */
	public function rowFactory(string $replicator, string $parent, string $name, ?string $replaced = null): array
	{
		return $replaced !== null
			? $this->rowFactories["\0setFactory\0" . $replaced] ?? []
			: $this->rowFactories[$parent . "\0" . $name] ?? $this->rowFactories[$replicator] ?? [];
	}

	private function keepFactory(string $key, Expr $factory, Frame $frame, ?string $hinted): void
	{
		foreach ($this->rowFactories[$key] ?? [] as [$kept, , $file]) {
			if ($kept === $factory && $file === $frame->getFile()) {
				return;
			}
		}

		$this->rowFactories[$key][] = [
			$factory,
			$frame->getLexicalClass(),
			$frame->getFile(),
			$frame->getEntryClass(),
			$hinted,
		];
	}

	/**
	 * What each call of the probed method on the traced object is handed as the probed argument, with the state there.
	 *
	 * @return list<array{FormsTraceState, array<string, true>}>
	 */
	public function getProbed(): array
	{
		return $this->probed;
	}

	/**
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		return [...$this->tree->getReadFiles(), ...$this->typedFiles];
	}

	/**
	 * An object of unknown origin added under a literal name in first-party code is at least the class PHPStan declares
	 * it as (a parameter typed BaseControl).
	 */
	private function declaredChild(Expr $parent, Expr $name, Expr $value, Frame $frame, PathState $state): PathState
	{
		$domain = $state->getDomain();
		$literal = $this->literals->stringOf($name, $frame);
		if (
			!$domain instanceof FormsTraceState
			|| $literal === null
			|| $this->types === null
			|| $this->boundary === null
			|| !$this->boundary->isFirstParty($frame->getStandingFile())
		) {
			return $state;
		}

		$tree = $domain->getComponentTree();
		$children = [];
		foreach (Values::of($parent, $frame, $state, $this) as $id => $_) {
			$child = ComponentTree::childId($id, $literal);
			if ($child !== null && isset($tree->held($id, $literal)[$child])) {
				$children[] = $child;
			}
		}

		if ($children === []) {
			return $state;
		}

		$read = [];
		$classes = $this->types->typeOf($value, $frame, $read)->getObjectClassNames();
		foreach ($read as $file) {
			$this->typedFiles[] = $file;
		}

		if (
			count($classes) !== 1
			|| !$this->reflectionProvider->hasClass($classes[0])
			|| !$this->reflectionProvider->getClass($classes[0])->is(IComponent::class)
		) {
			return $state;
		}

		foreach ($children as $child) {
			$domain = $domain->withRecord(
				$child,
				($domain->record($child) ?? new FieldRecord())->withDeclaredClass($classes[0]),
			);
		}

		return $state->withDomain($domain);
	}

	private function isA(string $class, string $of): bool
	{
		return $this->reflectionProvider->hasClass($class) && $this->reflectionProvider->getClass($class)->is($of);
	}

	/**
	 * @param class-string $class
	 */
	private function taggedChild(Expr $parent, Expr $name, string $class, Frame $frame, PathState $state): PathState
	{
		$domain = $state->getDomain();
		$literal = $this->boundString($name, $frame);
		if (!$domain instanceof FormsTraceState || $literal === null) {
			return $state;
		}

		$tree = $domain->getComponentTree();
		foreach (Values::of($parent, $frame, $state, $this) as $id => $_) {
			foreach ($tree->held($id, $literal) as $child => $__) {
				if (ValueId::isAllocation($child) && $this->isA(ValueId::allocatedClass($child), $class)) {
					continue;
				}

				$domain = $domain->withRecord(
					$child,
					($domain->record($child) ?? new FieldRecord())->withTaggedClass($class),
				);
			}
		}

		return $state->withDomain($domain);
	}

	private function boundString(Expr $expr, Frame $frame): ?string
	{
		for ($depth = 0; $expr instanceof Variable && is_string($expr->name) && $depth < 8; $depth++) {
			$bound = $frame->boundParameter($expr->name);
			if ($bound === null) {
				break;
			}

			[$expr, $frame] = $bound;
		}

		return $this->literals->stringOf($expr, $frame);
	}

	/**
	 * A written value: its literal type, or PHPStan's type of it where it is written in first-party code (null for
	 * anything else, any value a control accepts).
	 */
	private function written(Expr $value, Frame $frame): ?Type
	{
		$literal = $this->literals->of($value, $frame);
		if ($literal !== null || $this->types === null || $this->boundary === null) {
			return $literal;
		}

		if (!$this->boundary->isFirstParty($frame->getStandingFile())) {
			return null;
		}

		$read = [];
		$type = $this->types->typeOf($value, $frame, $read);
		foreach ($read as $file) {
			$this->typedFiles[] = $file;
		}

		return $type instanceof MixedType ? null : $type;
	}

	/**
	 * The keys of items the trace does not read as a literal, by their type.
	 */
	private function itemKeys(Expr $items, bool $useKeys, string $control, Frame $frame): ?Type
	{
		if ($items instanceof Array_ || $items instanceof ClassConstFetch) {
			return null;
		}

		$type = $this->written($items, $frame);

		return $type === null ? null : ChoiceKeys::ofItems($type, $useKeys, ChoiceModel::groupsItems($control));
	}

	/**
	 * What a filter returns, by the callable's declared or inferred return type; null where it is not known.
	 */
	private function filterResult(Expr $filter, Frame $frame): ?Type
	{
		if ($this->types === null || !$this->firstParty($frame)) {
			return null;
		}

		$read = [];
		$type = $this->types->typeOf($filter, $frame, $read);
		foreach ($read as $file) {
			$this->typedFiles[] = $file;
		}

		if (!$type->isCallable()->yes()) {
			return null;
		}

		$returns = [];
		foreach ($type->getCallableParametersAcceptors(new OutOfClassScope()) as $acceptor) {
			$returns[] = $acceptor->getReturnType();
		}

		$result = TypeCombinator::union(...$returns);

		return $returns === [] || $result instanceof MixedType ? null : $result;
	}

	private function firstParty(Frame $frame): bool
	{
		return $this->boundary !== null && $this->boundary->isFirstParty($frame->getStandingFile());
	}

	public function leaf(Stmt $stmt, Frame $frame, PathState $state): PathState
	{
		$state = $this->tree->leaf($stmt, $frame, $this->heldInProperties($stmt, $frame, $state));
		if ($this->keepsHandedResults && $frame->getCaller() === null) {
			$state = $this->handedResults($stmt, $frame, $state);
		}

		if ($stmt instanceof Unset_) {
			return $this->unsetBelowRows($stmt, $frame, $state);
		}

		if (!$stmt instanceof Expression || !$stmt->expr instanceof Assign) {
			return $state;
		}

		$target = $stmt->expr->var;
		if ($target instanceof Variable && is_string($target->name)) {
			return $this->heldIn($target->name, $stmt->expr->expr, $frame, $state);
		}

		if (
			$target instanceof PropertyFetch
			&& $target->name instanceof Identifier
			&& $target->name->toString() === 'containerClass'
		) {
			return $this->containerClassWritten($target->var, $stmt->expr->expr, $frame, $state);
		}

		if ($target instanceof ArrayDimFetch && $target->dim !== null) {
			$tagged = $this->taggedName($target->dim, $frame);

			return $tagged === null
				? $this->declaredChild($target->var, $target->dim, $stmt->expr->expr, $frame, $state)
				: $this->taggedChild($target->var, $target->dim, $tagged, $frame, $state);
		}

		$handlers = [$stmt->expr->expr];
		if ($target instanceof PropertyFetch && $stmt->expr->expr instanceof Array_) {
			$handlers = [];
			foreach ($stmt->expr->expr->items as $item) {
				$handlers[] = $item->value;
			}
		} elseif ($target instanceof ArrayDimFetch) {
			$target = $target->var;
		} else {
			return $state;
		}

		$domain = $state->getDomain();
		if (
			!$target instanceof PropertyFetch
			|| !$target->name instanceof Identifier
			|| strncmp($target->name->toString(), 'on', 2) !== 0
			|| !$domain instanceof FormsTraceState
		) {
			return $state;
		}

		$handlers = array_map([ClosureFromCallable::class, 'callable'], $handlers);
		$event = $target->name->toString();
		$registers = false;
		foreach ($handlers as $handler) {
			$registers = $registers || self::mayRegister($handler);
		}

		foreach (Values::of($target->var, $frame, $state, $this) as $id => $_) {
			if ($registers) {
				$this->registering[$id] = true;
			}

			if ($id === ValueId::ENTRY || $id === ValueId::UNKNOWN || ValueId::isAllocation($id)) {
				foreach ($handlers as $handler) {
					$record = self::recordOf($domain, $id)->withHandler($event, self::handlerName($handler));
					$domain = $domain->withRecord(
						$id,
						$event === 'onClick' ? $record->withClick(
							$handler,
							$frame->getLexicalClass()->getName(),
						) : $record,
					);
				}
			}
		}

		return $state->withDomain($domain);
	}

	/**
	 * The calls whose result a statement of the traced body hands on keep it as locals of their own, those of the call
	 * itself being gone with the statement.
	 */
	private function handedResults(Stmt $stmt, Frame $frame, PathState $state): PathState
	{
		foreach (HandedExpressions::inStatement($stmt) as $value) {
			if (!$value instanceof CallLike) {
				continue;
			}

			$forms = [];
			foreach (Values::of($value, $frame, $state, $this) as $id => $_) {
				if ($id !== ValueId::UNKNOWN) {
					$forms[$id] = true;
				}
			}

			$class = $forms === [] ? null : $this->receiverClass($value, $frame);
			if ($class !== null && $class->is(Container::class)) {
				$state = $state->withLocal(
					$frame->activation(),
					HandedExpressions::name($value),
					Values::of($value, $frame, $state, $this),
				);
			}
		}

		return $state;
	}

	/**
	 * A replicator's `$containerClass` written: its record keeps the class, null for one the trace does not know.
	 */
	private function containerClassWritten(Expr $replicator, Expr $class, Frame $frame, PathState $state): PathState
	{
		$domain = $state->getDomain();
		if (!$domain instanceof FormsTraceState) {
			return $state; // @codeCoverageIgnore every state of a forms trace holds a FormsTraceState
		}

		$written = $this->literals->stringOf($class, $frame);
		foreach (Values::of($replicator, $frame, $state, $this) as $id => $_) {
			$record = $domain->record($id);
			if ($record !== null) {
				$domain = $domain->withRecord($id, $record->withCall(ReplicatorRowClass::WRITTEN, $written));
			}
		}

		return $state->withDomain($domain);
	}

	/**
	 * A container read from a property of the traced object the trace saw no write to is one object of the property's
	 * declared class, the same in every method of the class and open for what the trace does not read.
	 */
	private function heldInProperties(Node $node, Frame $frame, PathState $state): PathState
	{
		if ($frame->isForeign() || $frame->isFree()) {
			return $state;
		}

		if (
			$node instanceof Expression
			&& $node->expr instanceof Assign
			&& $node->expr->var instanceof PropertyFetch
			&& $node->expr->var->var instanceof Variable
			&& $node->expr->var->var->name === 'this'
			&& $node->expr->var->name instanceof Identifier
		) {
			$assigned = Values::of($node->expr->expr, $frame, $state, $this);
			if ($assigned !== []) {
				$state = $state->withField(ValueId::ENTRY, $node->expr->var->name->toString(), $assigned);
			}
		}

		$domain = $state->getDomain();
		if (!$domain instanceof FormsTraceState) {
			return $state; // @codeCoverageIgnore every state of a forms trace holds a FormsTraceState
		}

		foreach (self::propertiesRead($node) as $name) {
			if ($state->field(ValueId::ENTRY, $name) !== []) {
				continue;
			}

			$id = $this->propertyHolder($frame->getEntryClass(), $name);
			if ($id === null) {
				continue;
			}

			$tree = $domain->getComponentTree();
			if (!$tree->tracks($id)) {
				$domain = $domain->withComponentTree($tree->withParent($id, ComponentTreeState::UNREAD_CREATOR));
			}

			$state = $state->withDomain($domain)->withField(ValueId::ENTRY, $name, [$id => true]);
		}

		return $state;
	}

	/**
	 * The properties of $this a statement reads, those of a call its arguments and its receiver read.
	 *
	 * @return list<string>
	 */
	private static function propertiesRead(Node $node): array
	{
		$known = $node->getAttribute(self::PROPERTIES_READ);
		if (is_array($known)) {
			/** @var list<string> $known */
			return $known;
		}

		$searched = [$node];
		if ($node instanceof CallLike) {
			$searched = $node->getRawArgs();
			if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
				$searched[] = $node->var;
			}
		}

		$names = [];
		(new NodeFinder())->find($searched, static function (Node $inner) use (&$names): bool {
			if (
				$inner instanceof PropertyFetch
				&& $inner->var instanceof Variable
				&& $inner->var->name === 'this'
				&& $inner->name instanceof Identifier
			) {
				$names[$inner->name->toString()] = true;
			}

			return false;
		});
		$names = array_map('strval', array_keys($names));
		$node->setAttribute(self::PROPERTIES_READ, $names);

		return $names;
	}

	private function propertyHolder(ClassReflection $class, string $name): ?string
	{
		if (!$class->hasNativeProperty($name)) {
			return null;
		}

		$property = $class->getNativeProperty($name);
		$names = $property->getReadableType()->getObjectClassNames();
		if (count($names) !== 1 || !$this->reflectionProvider->hasClass($names[0])) {
			return null;
		}

		$held = $this->reflectionProvider->getClass($names[0]);
		$file = $property->getDeclaringClass()->getFileName();

		return $held->is(Container::class) && $file !== null
			? ValueId::allocation($held->getName(), $file . '::$' . $name, 0)
			: null;
	}

	/**
	 * The locals a control is assigned to: a scoped button is named by them where its submission is tested
	 * (`$quick->isSubmittedBy()`).
	 */
	private function heldIn(string $name, Expr $value, Frame $frame, PathState $state): PathState
	{
		$domain = $state->getDomain();
		if (!$domain instanceof FormsTraceState) {
			return $state; // @codeCoverageIgnore every state of a forms trace holds a FormsTraceState
		}

		$changed = false;
		foreach (Values::of($value, $frame, $state, $this) as $id => $_) {
			$record = $domain->record($id);
			if ($record !== null && ValueId::isAllocation($id)) {
				$domain = $domain->withRecord($id, $record->withVariable($name));
				$changed = true;
			}
		}

		return $changed ? $state->withDomain($domain) : $state;
	}

	/**
	 * Reading the values changes no child: what the followed body hands to code the trace does not read (a mapped
	 * object's constructor, the controls' getters) does not reach the tree.
	 */
	public function skipsCall(ReflectionMethod $target, Frame $frame): bool
	{
		return in_array(
			$target->getDeclaringClass()->getName() . '::' . strtolower($target->getName()),
			self::VALUE_READS,
			true,
		) || $this->tree->skipsCall($target, $frame);
	}

	public function models(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return $this->tree->models($target, $receiver, $frame);
	}

	/**
	 * A first-party add method tagged `@orisai-nette-form-adds` (one name) or `@orisai-nette-form-replicator` (on itself or the class it returns) is
	 * what its tag says: the catalog's container factory answers it, not its body.
	 */
	public function replaces(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		$declaring = $target->getDeclaringClass()->getName();
		if (!$this->reflectionProvider->hasClass($declaring)) {
			return false; // @codeCoverageIgnore reflection knows the declaring class of a method of a reflected class
		}

		$class = $this->reflectionProvider->getClass($declaring);
		if (!$class->is(Container::class) || !$class->hasNativeMethod($target->getName())) {
			return false;
		}

		$method = $class->getNativeMethod($target->getName());

		return $this->catalog->replicatorMetaForMethod($method) !== null
			&& $this->factories->factoryOf($class, $target->getName(), $target) !== null;
	}

	public function boundaryCall(ReflectionMethod $target, $call, Frame $frame, PathState $state): ?array
	{
		$effect = $this->tree->boundaryCall($target, $call, $frame, $state);
		if ($effect !== null) {
			$effect[1] = $this->created($target->getName(), $call, $frame, $effect[1]);
		}

		return $effect;
	}

	public function undeclaredCall(ClassReflection $receiver, $call, Frame $frame, PathState $state): ?array
	{
		$effect = $this->tree->undeclaredCall($receiver, $call, $frame, $state);
		if ($effect !== null && $call->name instanceof Identifier) {
			$effect[1] = $this->created($call->name->toString(), $call, $frame, $effect[1]);
		}

		return $effect ?? $this->extensionAdd($receiver, $call, $frame, $state);
	}

	/**
	 * An `add*()` method a container does not declare (`Container::extensionMethod()`) with a literal name adds a child
	 * of that name whose class the trace does not know, and may add others: the container is open for it.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array{0: string, 1: PathState}|null
	 */
	private function extensionAdd(ClassReflection $receiver, $call, Frame $frame, PathState $state): ?array
	{
		$domain = $state->getDomain();
		$first = $call->getArgs()[0]->value ?? null;
		if (
			$call instanceof StaticCall
			|| !$call->name instanceof Identifier
			|| strncmp(strtolower($call->name->toString()), 'add', 3) !== 0
			|| strlen($call->name->toString()) === 3
			|| $call->isPartialFunctionApplication()
			|| !$receiver->is(Container::class)
			|| $first === null
			|| !$domain instanceof FormsTraceState
		) {
			return null;
		}

		$name = $this->literals->stringOf($first, $frame);
		$tree = $domain->getComponentTree();
		$parents = [];
		foreach (Values::of($call->var, $frame, $state, $this) as $id => $_) {
			if ($tree->tracks($id)) {
				$parents[$id] = true;
			}
		}

		if ($name === null || $parents === []) {
			return null;
		}

		$children = [];
		foreach ($parents as $parent => $_) {
			$this->adds->add($parent, $name, $frame, $call);
			$child = ComponentTree::childId($parent, $name);
			$held = $child === null ? [] : [$child => true];
			$children += $held;
			$tree = count($parents) === 1
				? $tree->withPresent($parent, $name, $held)
				: $tree->withMaybePresent($parent, $name, $held);
			$tree = $tree->withOpened($parent, FormShapeProjection::EXTENSION_ADD);
		}

		return [
			Flow::NEXT,
			$state->withDomain($domain->withComponentTree($tree))
				->withLocal($frame->activation(), ValueId::result($call), $children),
		];
	}

	public function callsBack(ReflectionMethod $target, $call, Frame $frame, PathState $state): array
	{
		return $this->tree->callsBack($target, $call, $frame, $state);
	}

	/**
	 * An allocation of a Kdyby replicator whose own code (its constructor, attached() and the methods they reach)
	 * first-party code does not override.
	 */
	private function isKdybyReplicator(string $id): bool
	{
		if (!ValueId::isAllocation($id) || !$this->reflectionProvider->hasClass(ValueId::allocatedClass($id))) {
			return false;
		}

		$class = $this->reflectionProvider->getClass(ValueId::allocatedClass($id));

		return $class->is(KdybyReplicatorContainer::class)
			&& $class->getNativeReflection()->getMethod('attached')->getDeclaringClass()->getName()
				=== KdybyReplicatorContainer::class;
	}

	/**
	 * Whether the frame runs in Kdyby's replicator code, which adds and removes rows only: what it hands to code the
	 * trace does not read opens nothing.
	 */
	private function inKdybyReplicator(Frame $frame): bool
	{
		for ($at = $frame; $at !== null; $at = $at->getCaller()) {
			if ($at->getLexicalClass()->getName() === KdybyReplicatorContainer::class) {
				return true;
			}

			if ($this->boundary === null || $this->boundary->isFirstParty($at->getStandingFile())) {
				return false;
			}
		}

		return false;
	}

	public function value(Expr $expr, Frame $frame, PathState $state, ?string $assignedTo): array
	{
		return $this->rulesValue($expr, $frame, $state) ?? $this->tree->value($expr, $frame, $state, $assignedTo);
	}

	public function iterated(Expr $expr, Frame $frame, PathState $state): array
	{
		$ids = $this->tree->iterated($expr, $frame, $state);
		if (
			!($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall)
			|| !$expr->name instanceof Identifier
			|| !in_array($expr->name->toLowerString(), ['getcontainers', 'getcomponents'], true)
		) {
			return $ids;
		}

		foreach (Values::of($expr->var, $frame, $state, $this) as $id => $_) {
			$row = $this->adds->unnamedOf($id);
			if ($row !== null && ComponentTreeModel::tree($state)->tracks($row)) {
				$ids[$row] = true;
			}
		}

		return $ids;
	}

	public function iteratedItems(Expr $expr, Frame $frame): ?array
	{
		return $this->tree->iteratedItems($expr, $frame);
	}

	public function holdsFields(string $id): bool
	{
		return $this->tree->holdsFields($id);
	}

	public function handsOver(CallLike $call, Frame $frame, PathState $state): bool
	{
		return $this->tree->handsOver($call, $frame, $state);
	}

	public function escaped(array $ids, Frame $frame, PathState $state): PathState
	{
		if ($this->firing !== null) {
			return $state;
		}

		if ($this->inKdybyReplicator($frame)) {
			return $state;
		}

		$attaching = $this->attaching[$frame->activation()] ?? false;
		unset($this->attaching[$frame->activation()]);
		$rest = [];
		foreach ($ids as $id => $_) {
			if (!$attaching || !$this->isKdybyReplicator($id)) {
				$rest[$id] = true;
			}
		}

		if ($rest === $ids) {
			return $this->tree->escaped($ids, $frame, $state);
		}

		// Attaching a Kdyby replicator runs Kdyby's attached(), which the component model runs as the monitor its
		// constructor registers: what the replicator holds is out of sight, its own children are not.
		$reached = Values::reachable($ids, $state);
		foreach ($reached as $id => $_) {
			if ($this->isKdybyReplicator($id)) {
				unset($reached[$id]);
			}
		}

		return $this->tree->escaped($reached, $frame, $state);
	}

	public function exposed(array $ids, Stmt $stmt, Frame $frame, PathState $state): PathState
	{
		return $this->firing !== null ? $state : $this->tree->exposed($ids, $stmt, $frame, $state);
	}

	public function opaqueCall(OpaqueCall $call, Frame $frame, PathState $state): PathState
	{
		if ($this->firing !== null) {
			return $state;
		}

		return $this->inKdybyReplicator($frame) ? $state : $this->tree->opaqueCall($call, $frame, $state);
	}

	public function receiverClass(Expr $receiver, Frame $frame): ?ClassReflection
	{
		return $this->tree->receiverClass($receiver, $frame);
	}

	public function eventHandlers($call, ClassReflection $receiver, Frame $frame): ?array
	{
		return $frame === $this->firing ? [] : $this->tree->eventHandlers($call, $receiver, $frame);
	}

	/**
	 * Whether a handler stored on the object may add a component: a closure whose body calls an `add*()` method or
	 * writes an offset, or a handler whose body is not at hand.
	 */
	public function mayAddOnEvent(string $id): bool
	{
		return isset($this->registering[$id]);
	}

	private static function mayRegister(Expr $handler): bool
	{
		if (!$handler instanceof Closure && !$handler instanceof ArrowFunction) {
			return true;
		}

		return (new NodeFinder())->findFirst(
			$handler instanceof Closure ? $handler->stmts : [$handler->expr],
			static fn (Node $node): bool => ($node instanceof Assign && $node->var instanceof ArrayDimFetch)
				|| (
					($node instanceof MethodCall || $node instanceof NullsafeMethodCall)
					&& $node->name instanceof Identifier
					&& strncmp($node->name->toLowerString(), 'add', 3) === 0
				),
		) !== null;
	}

	/**
	 * The frame TracedFormShapes fires the events of the traced forms in: while the handlers run, what they hand to
	 * code the trace does not read opens nothing.
	 */
	public function fireIn(?Frame $frame): void
	{
		$this->firing = $frame;
	}

	public function terminates(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return $this->tree->terminates($target, $receiver, $frame);
	}

	/**
	 * A clone of a local, a property of `$this` or a child of either holding only forms containers the trace created,
	 * whose class keeps nette/forms' __clone(), which throws; anything else may complete.
	 *
	 * @return non-empty-list<string>|null
	 */
	public function throwsAt(Expr $operation, Frame $frame, PathState $state): ?array
	{
		$cloned = null;
		if ($operation instanceof Clone_) {
			$cloned = $operation->expr;
		} elseif (
			$operation instanceof FuncCall
			&& $operation->name instanceof Name
			&& $operation->name->toLowerString() === 'clone'
			&& !$operation->isPartialFunctionApplication()
			&& isset($operation->getArgs()[0])
			&& !$operation->getArgs()[0]->unpack
		) {
			$cloned = $operation->getArgs()[0]->value;
		}

		if ($cloned === null || !self::readsHeld($cloned)) {
			return null;
		}

		$ids = Values::of($cloned, $frame, $state, $this);
		if ($ids === []) {
			return null;
		}

		foreach ($ids as $id => $_) {
			$class = ValueId::isAllocation($id) ? ValueId::allocatedClass($id) : null;
			if ($class === null || !$this->reflectionProvider->hasClass($class)) {
				return null;
			}

			$reflection = $this->reflectionProvider->getClass($class);
			if (
				!$reflection->is(Container::class)
				|| !$reflection->hasNativeMethod('__clone')
				|| $reflection->getNativeMethod('__clone')->getDeclaringClass()->getName() !== Container::class
			) {
				return null;
			}
		}

		return [NotImplementedException::class];
	}

	/**
	 * A local, a property of `$this` or a child of either read by literal names: what the path holds there, with no call
	 * evaluated again.
	 */
	private static function readsHeld(Expr $expr): bool
	{
		while ($expr instanceof ArrayDimFetch) {
			if (ComponentPath::offsetName($expr->dim) === null) {
				return false;
			}

			$expr = $expr->var;
		}

		if ($expr instanceof PropertyFetch) {
			return $expr->var instanceof Variable && $expr->var->name === 'this' && $expr->name instanceof Identifier;
		}

		return $expr instanceof Variable && is_string($expr->name) && $expr->name !== 'this';
	}

	public function mayTerminate(string $methodName): bool
	{
		return $this->tree->mayTerminate($methodName);
	}

	public function condition(Expr $condition, Frame $frame, PathState $state): ?bool
	{
		return $this->tree->condition($condition, $frame, $state);
	}

	public function allocation(
		New_ $call,
		ClassReflection $class,
		string $id,
		Frame $frame,
		PathState $state
	): ?PathState
	{
		$replicator = $this->catalog->replicatorMetaForContainerType(new ObjectType($class->getName())) !== null;
		if ($replicator) {
			foreach (array_values($call->getArgs()) as $position => $arg) {
				if (self::isRowFactory($arg->value)) {
					$constructor = $class->hasConstructor() && $arg->name === null ? $class->getConstructor() : null;
					$this->keepFactory($id, $arg->value, $frame, $constructor === null
						? null
						: ReplicatorRowClass::ofCallableParameter($this->reflectionProvider, $constructor, $position));

					break;
				}
			}
		}

		$allocated = $this->tree->allocation($call, $class, $id, $frame, $state);
		$domain = ($allocated ?? $state)->getDomain();
		if (!$replicator || !$domain instanceof FormsTraceState || $domain->record($id) !== null) {
			return $allocated;
		}

		// A replicator's record keeps the row factory setFactory() replaces on each path.
		return ($allocated ?? $state)->withDomain($this->withAnyRow(
			$domain->withRecord($id, new FieldRecord()),
			$id,
			$class->getName(),
		));
	}

	/**
	 * The object standing in for the rows of a replicator the code reads under a name the trace does not know.
	 */
	public static function anyRow(string $replicator, string $class): string
	{
		return ValueId::allocation($class, FormShapeProjection::ANY_ROW . sha1($replicator), 0);
	}

	private function withAnyRow(FormsTraceState $domain, string $replicator, string $class): FormsTraceState
	{
		$row = self::anyRow(
			$replicator,
			ReplicatorRowClass::ofReplicator($this->reflectionProvider, $class, null) ?? Container::class,
		);
		$this->adds->standsForUnnamed($replicator, $row);

		return $domain->withComponentTree(
			$domain->getComponentTree()->withParent($row, ComponentTreeState::UNREAD_CREATOR),
		);
	}

	/**
	 * A container the row factory gives a row is no object of the trace: what the code adds to it opens it.
	 *
	 * @param array<string, true> $receivers
	 */
	private function withAddsBelowRows(array $receivers, FormsTraceState $domain): FormsTraceState
	{
		foreach ($receivers as $id => $_) {
			$root = self::rootOf($id);
			if ($root !== $id && FormShapeProjection::isRow($this->reflectionProvider, $root)) {
				$domain = $domain->withComponentTree(
					$domain->getComponentTree()->withParent($id, ComponentTreeState::ESCAPED),
				);
			}
		}

		return $domain;
	}

	/**
	 * A container the row factory gives a row is of no class the trace knows, so unset() of its child is no call.
	 */
	private function unsetBelowRows(Unset_ $stmt, Frame $frame, PathState $state): PathState
	{
		$domain = $state->getDomain();
		if (!$domain instanceof FormsTraceState) {
			return $state; // @codeCoverageIgnore every state of a forms trace holds a FormsTraceState
		}

		foreach ($stmt->vars as $var) {
			if ($var instanceof ArrayDimFetch && $var->dim !== null) {
				$receivers = $this->containerBelow($var->var, $frame, $state);
				$domain = $this->withRemovalsFromRows($receivers, $var->dim, true, $frame, $state, $domain);
			}
		}

		return $state->withDomain($domain);
	}

	/**
	 * What an expression reads, a child of what the trace does not know by its path.
	 *
	 * @return array<string, true>
	 */
	private function containerBelow(Expr $expr, Frame $frame, PathState $state): array
	{
		$ids = Values::of($expr, $frame, $state, $this);
		unset($ids[ValueId::UNKNOWN]);
		if ($ids !== [] || !$expr instanceof ArrayDimFetch || $expr->dim === null) {
			return $ids;
		}

		$name = $this->literals->stringOf($expr->dim, $frame)
			?? ($expr->dim instanceof Int_ ? (string) $expr->dim->value : null);
		foreach ($this->containerBelow($expr->var, $frame, $state) as $parent => $_) {
			$child = ComponentTree::childId($parent, $name);
			if ($child !== null) {
				$ids[$child] = true;
			}
		}

		return $ids;
	}

	private static function rootOf(string $id): string
	{
		while (($child = ComponentTree::childOf($id)) !== null) {
			$id = $child[0];
		}

		return $id;
	}

	/**
	 * What the code removes from one row of a replicator, or from a container below it, any row may lack.
	 *
	 * @param array<string, true> $receivers
	 * @param Expr $removed the name of the component, or the component
	 */
	private function withRemovalsFromRows(
		array $receivers,
		Expr $removed,
		bool $isName,
		Frame $frame,
		PathState $state,
		FormsTraceState $domain
	): FormsTraceState
	{
		foreach ($receivers as $id => $_) {
			if (!FormShapeProjection::isRow($this->reflectionProvider, self::rootOf($id))) {
				continue;
			}

			$names = [];
			if ($isName) {
				$names[] = $this->literals->stringOf($removed, $frame);
			} else {
				foreach (Values::of($removed, $frame, $state, $this) as $component => $__) {
					$child = ComponentTree::childOf($component);
					$names[] = $child !== null && $child[0] === $id ? $child[1] : null;
				}

				if (
					(
						$names === []
						|| $names === [null]
					)
					&& $removed instanceof ArrayDimFetch
					&& $removed->dim !== null
				) {
					$names = [$this->literals->stringOf($removed->dim, $frame)];
				}
			}

			foreach ($names === [] ? [null] : $names as $name) {
				$domain = $domain->withRemoval($id, $name ?? FormShapeProjection::ANY_FIELD);
			}
		}

		return $domain;
	}

	/**
	 * SmartObject's `$container->values` is getValues(), and writing it setValues() (`@property ArrayHash $values` of
	 * Nette\Forms\Container); `$form->renderer` is getRenderer().
	 */
	public function magicAccessor(ClassReflection $class, string $property, bool $write): ?string
	{
		if ($property === 'values' && $class->is(Container::class)) {
			return $write ? 'setValues' : 'getValues';
		}

		if ($property === 'renderer' && !$write && $class->is(Form::class)) {
			return 'getRenderer';
		}

		return $this->tree->magicAccessor($class, $property, $write);
	}

	public function beforeCall(CallLike $call, Frame $frame, PathState $state): PathState
	{
		$state = $this->tree->beforeCall($call, $frame, $this->heldInProperties($call, $frame, $state));
		if (
			$call instanceof MethodCall
			&& $call->name instanceof Identifier
			&& in_array($call->name->toLowerString(), ['addcomponent', 'offsetset'], true)
		) {
			$this->attaching[$frame->activation()] = true;
		} else {
			unset($this->attaching[$frame->activation()]);
		}

		if (
			!($call instanceof MethodCall || $call instanceof NullsafeMethodCall)
			|| !$call->name instanceof Identifier
			|| $call->isPartialFunctionApplication()
		) {
			return $state;
		}

		$name = $call->name->toString();
		$method = strtolower($name);
		$this->keepRowFactory($name, $call, $frame, $state);
		$this->probed($method, $call, $frame, $state);
		$domain = $state->getDomain();
		if (!$domain instanceof FormsTraceState) {
			return $state; // @codeCoverageIgnore every state of a forms trace holds a FormsTraceState
		}

		$receivers = Values::of($call->var, $frame, $state, $this);
		if (strncmp($method, 'add', 3) === 0 || $method === 'offsetset') {
			$domain = $this->withAddsBelowRows($receivers, $domain);
			$state = $state->withDomain($domain);
			foreach ($receivers as $id => $_) {
				if (ComponentTree::isChild($id) && !$domain->getComponentTree()->tracks($id)) {
					$this->adds->addToUnfollowed($id);
				}
			}
		}

		if ($method === 'offsetunset' || $method === 'removecomponent') {
			$removed = $call->getArgs()[0]->value ?? null;
			$domain = $removed === null
				? $domain
				: $this->withRemovalsFromRows($receivers, $removed, $method === 'offsetunset', $frame, $state, $domain);
			$state = $state->withDomain($domain);
		}

		$disabler = false;
		foreach ($receivers as $id => $_) {
			$class = $id === ValueId::ENTRY
				? $frame->getEntryClass()->getName()
				: (ValueId::isAllocation($id) ? ValueId::allocatedClass($id) : null);
			if (
				$class !== null
				&& $domain->getComponentTree()->tracks($id)
				&& $this->catalog->isFormDisabler($class, $name)
			) {
				$domain = self::disabled($domain, $id, count($receivers) === 1, 0);
				$disabler = true;
			}
		}

		if ($disabler) {
			return $state->withDomain($domain);
		}

		if ($method === 'setrenderer') {
			$renderer = $this->rendererOf($call->getArgs()[0]->value ?? null, $frame, $state);
			foreach ($receivers as $id => $_) {
				$domain = $domain->withRecord(
					$id,
					self::recordOf($domain, $id)->withRenderer($renderer, count($receivers) === 1),
				);
			}

			return $state->withDomain($domain);
		}

		if (!isset(BuiltInModifiers::NAMES[$method]) || ($method === 'setfixedvalue' && !$this->hasFixedValue())) {
			$argument = $call->getArgs()[0]->value ?? null;
			$literal = null;
			if ($argument !== null) {
				$literal = $method === 'setfactory'
					? $this->keepReplacedRowFactory($argument, $frame)
					: $this->literals->stringOf($argument, $frame);
			}

			foreach ($receivers as $id => $_) {
				$record = $domain->record($id);
				if ($record !== null) {
					$record = $record->withCall($method, $literal);
					$domain = $domain->withRecord($id, isset(self::REPLICATOR_CLICKS[$method])
						? $this->replicatorClick($record, $method, $call, $frame)
						: $record);
				}
			}

			return $state->withDomain($domain);
		}

		$targets = [];
		foreach (Values::of($call->var, $frame, $state, $this) as $id => $_) {
			$rules = self::rulesOf($id);
			$targets[$rules === null ? $id : $rules[1]] = $rules === null ? 0 : $rules[0];
		}

		$exact = count($targets) === 1;
		foreach ($targets as $id => $depth) {
			$record = $this->modified(
				self::recordOf($domain, $id),
				$id === ValueId::ENTRY
					? $frame->getEntryClass()->getName()
					: (ValueId::isAllocation($id) ? ValueId::allocatedClass($id) : ''),
				$method,
				$call,
				$depth,
				$exact,
				$frame,
				$state,
			);
			$domain = $domain->withRecord($id, $record);
			if (in_array($method, ['setdefaults', 'setvalues'], true)) {
				$domain = $this->writtenValues($domain, $id, $call->getArgs()[0]->value ?? null, $frame);
			}
		}

		return $state->withDomain($domain);
	}

	public function mayOverride(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return $this->tree->mayOverride($target, $receiver, $frame);
	}

	/**
	 * @param list<Stmt> $stmts
	 */
	public function unreachable(array $stmts, Frame $frame, PathState $state): PathState
	{
		return $this->tree->unreachable($stmts, $frame, $state);
	}

	/**
	 * The record of each object the call created (an allocation at its name), the items of a choice control read from
	 * its third argument.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private function created(string $factory, $call, Frame $frame, PathState $state): PathState
	{
		$domain = $state->getDomain();
		if (
			!$domain instanceof FormsTraceState
			|| !$call->name instanceof Identifier
			|| $call->isPartialFunctionApplication()
		) {
			return $state; // @codeCoverageIgnore a forms trace calls a factory only by name with arguments
		}

		foreach ($state->local($frame->activation(), ValueId::result($call)) as $id => $_) {
			if (
				!ValueId::isAllocation($id)
				|| $id !== ValueId::allocation(
					ValueId::allocatedClass($id),
					$frame->getFile(),
					$call->name->getStartFilePos(),
					false,
					$frame,
				)
			) {
				continue;
			}

			$class = ValueId::allocatedClass($id);
			$reflection = $this->reflectionProvider->hasClass($class)
				? $this->reflectionProvider->getClass($class)
				: null;
			$items = $reflection !== null && ($reflection->is(ChoiceControl::class) || $reflection->is(
				MultiChoiceControl::class,
			))
				? ($call->getArgs()[2]->value ?? null)
				: null;
			$record = FieldRecord::created(
				$factory,
				$items,
				$frame->getLexicalClass()->getName(),
				$items === null ? null : $this->itemKeys($items, true, $class, $frame),
			);
			$omitted = $reflection !== null && $reflection->is(Button::class)
				? self::buttonOmitsItself()
				: $reflection !== null && $reflection->is(CsrfProtection::class);
			if ($omitted) {
				$record = $record->withOmitted(Certainty::HAPPENS);
			}

			$tagged = $this->taggedClass($call, $frame);
			if ($tagged !== null && !$this->isA($class, $tagged)) {
				$record = $record->withTaggedClass($tagged);
			}

			$existing = $domain->record($id);
			$domain = $domain->withRecord($id, $existing === null ? $record : $existing->joinedWith($record));
			if ($this->catalog->replicatorMetaForContainerType(new ObjectType($class)) !== null) {
				$domain = $this->withAnyRow($domain, $id, $class);
			}
		}

		return $state->withDomain($domain);
	}

	/**
	 * Whether the installed Button's constructor calls setOmitted(), as it does from nette/forms 3.2.
	 */
	private static function buttonOmitsItself(): bool
	{
		$forms = NetteInstalledVersions::get()->getVersion('nette/forms');

		return $forms !== null && version_compare($forms, '3.2.0', '>=');
	}

	/**
	 * A child added under the value of a parameter an `@orisai-nette-form-adds $name Class` tag names, in the tagged body or a body it
	 * hands the parameter to, is of the tag's class; the body still decides its modifiers.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return class-string|null
	 */
	private function taggedClass($call, Frame $frame): ?string
	{
		foreach ($call->getArgs() as $position => $arg) {
			if ($arg->name !== null ? $arg->name->toString() === 'name' : $position === 0) {
				return $this->taggedName($arg->value, $frame);
			}
		}

		return null;
	}

	/**
	 * @return class-string|null
	 */
	private function taggedName(Expr $expr, Frame $frame): ?string
	{
		for ($depth = 0; $expr instanceof Variable && is_string($expr->name) && $depth < 8; $depth++) {
			$class = $this->tagsOf($frame)[$expr->name] ?? null;
			if ($class !== null) {
				return $class;
			}

			$bound = $frame->boundParameter($expr->name);
			if ($bound === null) {
				return null;
			}

			[$expr, $frame] = $bound;
		}

		return null;
	}

	/**
	 * @return array<string, class-string>
	 */
	private function tagsOf(Frame $frame): array
	{
		$class = $frame->getLexicalClass();
		$key = $class->getName() . '::' . $frame->getMethodName();
		if (isset($this->tags[$key])) {
			return $this->tags[$key];
		}

		$tags = [];
		if ($frame->getMethodName() !== '' && $class->hasNativeMethod($frame->getMethodName())) {
			foreach ($this->catalog->addsSpecsForMethod($class->getNativeMethod($frame->getMethodName())) as $spec) {
				$tagged = $spec->getControlClass();
				if (
					$tagged !== null
					&& ComponentClassName::isComponent($tagged)
					&& $this->reflectionProvider->hasClass($tagged)
				) {
					$tags[$spec->getParameterName()] = $this->reflectionProvider->getClass($tagged)->getName();
				}
			}
		}

		return $this->tags[$key] = $tags;
	}

	/**
	 * @param string $class the class of the object called, '' where it is not known
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private function modified(
		FieldRecord $record,
		string $class,
		string $method,
		$call,
		int $depth,
		bool $exact,
		Frame $frame,
		PathState $state
	): FieldRecord
	{
		$args = $call->getArgs();
		$first = $args[0]->value ?? null;
		switch ($method) {
			case 'setrequired':
				return $depth > 0 ? $record : $record->withRequired($this->switched($first, $frame, $exact));
			case 'setnullable':
				return $record->withNullable($this->switched($first, $frame, $exact));
			case 'setdisabled':
				// A choice control handed an array disables those items and enables itself.
				$items = $first === null ? null : $this->written($first, $frame);
				if ($items !== null && $items->isArray()->yes()) {
					return $exact ? $record->withDisabled(Certainty::NEVER) : $record;
				}

				return $record->withDisabled($this->switched($first, $frame, $exact));
			case 'setomitted':
				return $record->withOmitted($this->switched($first, $frame, $exact));
			case 'setdefaultvalue':
			case 'setvalue':
				return $first === null ? $record : $record->withWritten($this->written($first, $frame));
			case 'setfixedvalue':
				// nette/forms 3.3.2: setDisabled()->setOmitted(false)->setValue($value).
				$record = $record->withDisabled($this->switched(null, $frame, $exact))->withOmitted(Certainty::NEVER);

				return $first === null ? $record : $record->withWritten($this->written($first, $frame));
			case 'setitems':
				$useKeys = isset($args[1]) ? $this->literals->of($args[1]->value, $frame) : null;

				$lexical = $frame->getLexicalClass();
				if (
					$first instanceof ClassConstFetch
					&& $first->class instanceof Name
					&& $first->class->toLowerString() === 'static'
					&& $first->name instanceof Identifier
				) {
					$lexical = HierarchyOverrides::lateStatic($this->overrides, $frame, $first->name->toString());
				}

				$byKeys = !isset($args[1]) || ($useKeys !== null && !$useKeys->isFalse()->yes());

				return $record->withItems(
					$lexical === null ? null : $first,
					$byKeys,
					$lexical === null ? '' : $lexical->getName(),
					$first === null || $lexical === null ? null : $this->itemKeys($first, $byKeys, $class, $frame),
					$exact,
				);
			case 'checkdefaultvalue':
				return $record->withUnchecked($this->switched($first, $frame, $exact, true));
			case 'addrule':
				$rule = $first === null ? null : $this->literals->stringOf($first, $frame);
				if ($rule === null) {
					return $record;
				}

				if ($rule === self::FILLED_RULE && $depth === 0) {
					return $record->withRequired($exact ? Certainty::HAPPENS : Certainty::MAYBE);
				}

				$enum = $args[2]->value ?? null;
				$enumClass = $rule === ':enum' && $enum !== null ? $this->literals->stringOf($enum, $frame) : null;

				return $enumClass !== null && $depth === 0
					? $record->withEnum($enumClass)
					: $record->withRule($rule, $depth > 0 || !$exact);
			case 'addfilter':
				if ($first instanceof Variable && !$this->firstParty($frame)) {
					// nette/forms handing on the filter it was given, which the first-party call recorded
					return $record;
				}

				return $record->withFiltered($first === null ? null : $this->filterResult($first, $frame));
			case 'setmappedtype':
				$class = $first === null ? null : $this->literals->stringOf($first, $frame);

				return $class === null ? $record : $record->withMappedType($class, $exact);
			case 'setvalidationscope':
				if ($first instanceof ConstFetch && strtolower($first->name->toString()) === 'null') {
					return $record->withoutScope();
				}

				return $record->withScope($this->scopeOf($first, $frame, $state))
					->withScopeLine(self::outsideLine($call, $frame));
			default:
				return $record;
		}
	}

	/**
	 * The renderer a setRenderer() argument is: the classes of the objects the trace created, else its first-party
	 * type; a null stands for the default renderer.
	 *
	 * @return Type|null null where the argument's class is not known
	 */
	private function rendererOf(?Expr $argument, Frame $frame, PathState $state): ?Type
	{
		if ($argument === null) {
			return null;
		}

		$classes = [];
		foreach (Values::of($argument, $frame, $state, $this) as $id => $_) {
			if (!ValueId::isAllocation($id)) {
				$classes = [];

				break;
			}

			$classes[] = new ObjectType(ValueId::allocatedClass($id));
		}

		$type = $classes === [] ? $this->written($argument, $frame) : TypeCombinator::union(...$classes);
		if ($type === null) {
			return null;
		}

		if (!$type->isNull()->no()) {
			$type = TypeCombinator::union(
				TypeCombinator::removeNull($type),
				new ObjectType(DefaultFormRenderer::class),
			);
		}

		return (new ObjectType(FormRenderer::class))->isSuperTypeOf($type)->yes() ? $type : null;
	}

	private function hasFixedValue(): bool
	{
		return $this->reflectionProvider->getClass(BaseControl::class)->hasNativeMethod('setFixedValue');
	}

	/**
	 * The replicator's add and remove buttons (kdyby/forms-replicator): addRemoveOnClick() scopes the button to nothing,
	 * both empty the form's onSuccess in their click handler and run the callback they are handed there.
	 *
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private function replicatorClick(FieldRecord $record, string $method, $call, Frame $frame): FieldRecord
	{
		if ($method === 'addremoveonclick') {
			$record = $record->withScope([])->withScopeLine(self::outsideLine($call, $frame));
		}

		foreach ($call->getArgs() as $arg) {
			if (!$arg->value instanceof ConstFetch) {
				$record = $record->withClick($arg->value, $frame->getLexicalClass()->getName());
			}
		}

		return $record;
	}

	/**
	 * The line of the call on the button made from outside the button's own methods: a scope a method of the button sets
	 * on itself belongs to the call of that method.
	 *
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private static function outsideLine($call, Frame $frame): int
	{
		$site = $call;
		while (
			($site instanceof MethodCall || $site instanceof NullsafeMethodCall)
			&& $site->var instanceof Variable
			&& $site->var->name === 'this'
			&& $frame->getCaller() !== null
			&& $frame->getCall() !== null
		) {
			$site = $frame->getCall();
			$frame = $frame->getCaller();
		}

		return $site->getStartLine();
	}

	/**
	 * A switch method's argument (`setRequired($value = true)`) by its literal or PHPStan's constant type of it; a
	 * message PHPStan types a string (`setRequired(t('…'))`) switches it on.
	 *
	 * @return Certainty::* unknown for an unreadable argument, maybe for a call that may be on another object too
	 */
	private function switched(?Expr $arg, Frame $frame, bool $exact, bool $inverted = false): string
	{
		if ($arg === null) {
			$on = !$inverted;
		} else {
			$type = $this->literals->of($arg, $frame);
			if ($type === null) {
				$typed = $this->written($arg, $frame);
				if (
					$typed === null
					|| !(
						(!$inverted && $typed->isString()->yes())
						|| $typed->isTrue()->yes()
						|| $typed->isFalse()->yes()
					)
				) {
					return Certainty::UNKNOWN;
				}

				$type = $typed;
			}

			$on = $inverted ? $type->isTrue()->no() : $type->isFalse()->no();
		}

		if (!$on) {
			return Certainty::NEVER;
		}

		return $exact ? Certainty::HAPPENS : Certainty::MAYBE;
	}

	/**
	 * @return list<string>|null
	 */
	private function scopeOf(?Expr $arg, Frame $frame, PathState $state): ?array
	{
		if (!$arg instanceof Array_) {
			return null;
		}

		$ids = [];
		foreach ($arg->items as $item) {
			if ($item->unpack) {
				return null;
			}

			$held = Values::of($item->value, $frame, $state, $this);
			if ($held === []) {
				return null;
			}

			foreach ($held as $id => $_) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	/**
	 * The values `setDefaults()`/`setValues()` write: each key of a literal array the controls it names, a nested array
	 * a container's; a value of unknown structure or with a key that is no literal every control below the container.
	 */
	private function writtenValues(
		FormsTraceState $domain,
		string $container,
		?Expr $values,
		Frame $frame
	): FormsTraceState
	{
		$tree = $domain->getComponentTree();
		if (!$values instanceof Array_) {
			foreach ($tree->children($container) as [, $held]) {
				foreach ($held as $id => $_) {
					$domain = $domain->withRecord($id, self::recordOf($domain, $id)->withWritten(null));
					$domain = $this->writtenValues($domain, $id, null, $frame);
				}
			}

			return $domain;
		}

		$next = 0;
		foreach ($values->items as $item) {
			if ($item->key === null) {
				$name = $item->unpack ? null : $next;
			} else {
				$key = $this->literals->of($item->key, $frame);
				$keys = $key === null ? [] : $key->toArrayKey()->getConstantScalarValues();
				$name = count($keys) === 1 && (is_int($keys[0]) || is_string($keys[0])) ? $keys[0] : null;
			}

			if ($name === null) {
				return $this->writtenValues($domain, $container, null, $frame);
			}

			if (is_int($name)) {
				$next = max($next, $name + 1);
			}

			foreach ($tree->held($container, (string) $name) as $id => $_) {
				if ($item->value instanceof Array_ && $tree->tracks($id)) {
					$domain = $this->writtenValues($domain, $id, $item->value, $frame);

					continue;
				}

				$domain = $domain->withRecord($id, self::recordOf($domain, $id)->withWritten(
					$this->written($item->value, $frame),
				));
			}
		}

		return $domain;
	}

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private function keepRowFactory(string $method, $call, Frame $frame, PathState $state): void
	{
		$args = $call->getArgs();
		$name = isset($args[0]) ? $this->literals->stringOf($args[0]->value, $frame) : null;
		if ($name === null) {
			return;
		}

		$meta = $this->catalog->replicatorMetaForAddMethod(
			strtolower($method) === 'adddynamic' ? 'addDynamic' : $method,
		);
		foreach (Values::of($call->var, $frame, $state, $this) as $parent => $_) {
			$class = $this->classOf($parent, $frame);
			$declared = $class !== null && $class->hasNativeMethod($method) ? $class->getNativeMethod($method) : null;
			$receiver = $meta === null ? $class : null;
			$tagged = $receiver !== null && $declared !== null
				? $this->catalog->replicatorMetaForMethod($declared)
				: null;
			if ($tagged !== null) {
				$position = $tagged->getFactoryArgPosition();
				$factory = $args[$position]->value ?? null;
				if ($factory !== null && self::isRowFactory($factory)) {
					$this->keepFactory(
						$parent . "\0" . $name,
						$factory,
						$frame,
						$this->hinted($declared, $args, $position),
					);
				}

				continue;
			}

			$returned = $receiver !== null && $declared !== null
				? ComponentClassName::of($declared->getVariants()[0]->getReturnType())
				: null;
			$position = $meta !== null
				? $meta->getFactoryArgPosition()
				: ($returned === null ? null : $this->replicatorPosition($returned));
			$factory = $position === null ? null : ($args[$position]->value ?? null);
			if ($position !== null && $factory !== null && self::isRowFactory($factory)) {
				$this->keepFactory(
					$parent . "\0" . $name,
					$factory,
					$frame,
					$this->hinted($declared, $args, $position),
				);
			}
		}
	}

	/**
	 * @param array<Arg> $args
	 */
	private function hinted(?ExtendedMethodReflection $method, array $args, int $position): ?string
	{
		return $method === null || $args[$position]->name !== null
			? null
			: ReplicatorRowClass::ofCallableParameter($this->reflectionProvider, $method, $position);
	}

	/**
	 * Kdyby's setFactory() replaces the row factory: the replacement is kept under a key the replicator's record holds as
	 * the call's argument, so the factory of each path is the last one called on it.
	 */
	private function keepReplacedRowFactory(Expr $factory, Frame $frame): string
	{
		if (!self::isRowFactory($factory)) {
			return "\0unknown";
		}

		$key = $frame->getFile() . ':' . $factory->getStartFilePos() . ':' . $frame->getEntryClass()->getName();
		$this->keepFactory("\0setFactory\0" . $key, $factory, $frame, null);

		return $key;
	}

	private function replicatorPosition(string $class): ?int
	{
		$meta = $this->catalog->replicatorMetaForClass($class);

		return $meta === null ? null : $meta->getFactoryArgPosition();
	}

	private function classOf(string $id, Frame $frame): ?ClassReflection
	{
		$class = $id === ValueId::ENTRY
			? $frame->getEntryClass()->getName()
			: (ValueId::isAllocation($id) ? ValueId::allocatedClass($id) : null);

		return $class !== null && $this->reflectionProvider->hasClass($class)
			? $this->reflectionProvider->getClass($class)
			: null;
	}

	/**
	 * A closure, an arrow function, a first-class callable, a callable array or an invokable object created there.
	 */
	private static function isRowFactory(Expr $factory): bool
	{
		return $factory instanceof Closure
			|| $factory instanceof ArrowFunction
			|| ($factory instanceof CallLike && $factory->isPartialFunctionApplication())
			|| ($factory instanceof Array_ && count($factory->items) === 2)
			|| ($factory instanceof New_ && $factory->class instanceof Name)
			|| (
				$factory instanceof StaticCall
				&& $factory->class instanceof Name
				&& $factory->class->toLowerString() === 'closure'
				&& $factory->name instanceof Identifier
				&& $factory->name->toLowerString() === 'fromcallable'
			);
	}

	/**
	 * @return array<string, true>|null
	 */
	private function rulesValue(Expr $expr, Frame $frame, PathState $state): ?array
	{
		if (
			!($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall)
			|| !$expr->name instanceof Identifier
			|| !isset(self::RULES_RETURNING[strtolower($expr->name->toString())])
		) {
			return null;
		}

		$step = self::RULES_RETURNING[strtolower($expr->name->toString())];
		$opens = in_array(strtolower($expr->name->toString()), ['addcondition', 'addconditionon', 'getrules'], true);
		$ids = [];
		foreach (Values::of($expr->var, $frame, $state, $this) as $id => $_) {
			$rules = self::rulesOf($id);
			if ($rules !== null) {
				$ids[self::RULES_PREFIX . max(0, $rules[0] + $step) . ':' . $rules[1]] = true;
			} elseif ($opens && (ValueId::isAllocation($id) || strncmp($id, 'cmp:', 4) === 0)) {
				$ids[self::RULES_PREFIX . $step . ':' . $id] = true;
			}
		}

		return $ids === [] ? null : $ids;
	}

	/**
	 * @return array{int, string}|null
	 */
	public static function rulesOf(string $id): ?array
	{
		if (strncmp($id, self::RULES_PREFIX, strlen(self::RULES_PREFIX)) !== 0) {
			return null;
		}

		[$depth] = explode(':', substr($id, strlen(self::RULES_PREFIX)), 2);

		return [(int) $depth, substr($id, strlen(self::RULES_PREFIX) + strlen($depth) + 1)];
	}

	/**
	 * A whole-container disabler (`@orisai-nette-form-disabler`) disables every control below the container.
	 */
	private static function disabled(
		FormsTraceState $domain,
		string $container,
		bool $exact,
		int $depth
	): FormsTraceState
	{
		foreach ($domain->getComponentTree()->children($container) as [, $held]) {
			foreach ($held as $id => $_) {
				$domain = $domain->withRecord(
					$id,
					self::recordOf($domain, $id)->withDisabled($exact ? Certainty::HAPPENS : Certainty::MAYBE),
				);
				if ($depth < 8 && $domain->getComponentTree()->tracks($id)) {
					$domain = self::disabled($domain, $id, $exact, $depth + 1);
				}
			}
		}

		return $domain;
	}

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private function probed(string $method, $call, Frame $frame, PathState $state): void
	{
		$domain = $state->getDomain();
		if ($this->probe === null || $this->probe[0] !== $method || !$domain instanceof FormsTraceState) {
			return;
		}

		$args = $call->getArgs();
		$arg = $args[$this->probe[1]] ?? null;
		foreach ($args as $position => $one) {
			if ($one->unpack || ($one->name !== null && $position <= $this->probe[1])) {
				$arg = null;
			}
		}

		if ($arg === null || !isset(Values::of($call->var, $frame, $state, $this)[ValueId::ENTRY])) {
			return;
		}

		$this->probed[] = [$domain, Values::of($arg->value, $frame, $state, $this)];
	}

	private static function recordOf(FormsTraceState $domain, string $id): FieldRecord
	{
		return $domain->record($id) ?? FieldRecord::created(null, null, '');
	}

	private static function handlerName(Expr $handler): string
	{
		if (
			$handler instanceof Array_
			&& count($handler->items) === 2
			&& $handler->items[0]->value instanceof Variable
			&& $handler->items[0]->value->name === 'this'
			&& $handler->items[1]->value instanceof String_
		) {
			return $handler->items[1]->value->value;
		}

		if (
			$handler instanceof MethodCall
			&& $handler->isPartialFunctionApplication()
			&& $handler->var instanceof Variable
			&& $handler->var->name === 'this'
			&& $handler->name instanceof Identifier
		) {
			return $handler->name->toString() . ($handler->isFirstClassCallable() ? '' : self::PARTIALLY_APPLIED);
		}

		return '{closure}';
	}

}
