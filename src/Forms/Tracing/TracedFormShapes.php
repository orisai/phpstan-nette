<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use Nette\Application\UI\Multiplier;
use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use Nette\Forms\Container;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Form;
use Nette\SmartObject;
use OriPhpstan\Nette\Component\Access\ComponentScopes;
use OriPhpstan\Nette\Component\Access\Positions;
use OriPhpstan\Nette\Component\Access\WrittenNames;
use OriPhpstan\Nette\Component\Model\EventSenders;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Analyzer\HandlerEnds;
use OriPhpstan\Nette\Forms\Cache\ComputationClaim;
use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use OriPhpstan\Nette\Forms\Cache\ExpressionDependencies;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Cache\TypeCanonicalizer;
use OriPhpstan\Nette\Forms\Catalog\NetteEffectiveControlValueTypeResolver;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Component\InterproceduralShapeKey;
use OriPhpstan\Nette\Forms\Graph\PropertyFormAccess;
use OriPhpstan\Nette\Forms\Graph\TemplateFormAccess;
use OriPhpstan\Nette\Forms\Index\RegistrationFact;
use OriPhpstan\Nette\Forms\Index\RegistrationIndex;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use OriPhpstan\Nette\Forms\Shape\ScopedSubmitter;
use OriPhpstan\Nette\Forms\Shape\SlotInterner;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\LocalAnswer;
use OriPhpstan\Nette\Forms\Shapes\ShapeAnswer;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTree;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeModel;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Nette\NetteTracing\HierarchyOverrides;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Nette\NetteTracing\SubclassUniverse;
use OriPhpstan\Nette\Support\MagicProperties;
use OriPhpstan\Nette\Support\OutsideStratum;
use OriPhpstan\Nette\Support\QuestionCycles;
use OriPhpstan\Trace\Compose\Composer;
use OriPhpstan\Trace\Compose\ExpressionTypes;
use OriPhpstan\Trace\Compose\Flow;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\PathState;
use OriPhpstan\Trace\Compose\ValueId;
use OriPhpstan\Trace\Debug\DumpedTrace;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Dispatch\DeclarationMemo;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Ir\CallSite;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\Support\AbsentSymbols;
use OriPhpstan\Trace\Support\InstalledPackages;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\QuestionMemo;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;
use function array_diff;
use function array_diff_key;
use function array_filter;
use function array_intersect;
use function array_intersect_key;
use function array_key_exists;
use function array_key_first;
use function array_keys;
use function array_map;
use function array_merge;
use function array_pop;
use function array_slice;
use function array_unique;
use function array_values;
use function assert;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_string;
use function ksort;
use function lcfirst;
use function max;
use function preg_match;
use function serialize;
use function sort;
use function strlen;
use function strncmp;
use function strtolower;
use function substr;
use function ucfirst;
use const PHP_INT_MAX;

/**
 * The form shapes traced per class, as the component tree is (TracedComponentChildren): the constructor and a read of
 * the path run on the forms domain, the form the path holds projected into a FormShape.
 *
 * @phpstan-type OutsideHolder array{string|null, FormShape|null, bool, list<string>, bool, FormShape|null}
 * @phpstan-type OutsideAdds array{traced: bool, holders: list<OutsideHolder>, files: list<string>, recorded: array<string, string>}
 */
final class TracedFormShapes implements FormShapes
{

	private const FORMAT_VERSION = 54;

	private const QUESTION = "forms\0";

	private const OUTSIDE_GUARD = "\0guard\0forms outside\0";

	/** A question asked beneath such a trace: the form without what methods add to it from outside. */
	private const WITHOUT_OUTSIDE = "without outside\0";

	private const STRATUM = "\0stratum";

	private const FORM_EVENTS = ['onSuccess', 'onSubmit', 'onError', 'onValidate'];

	private ReflectionProvider $reflectionProvider;

	private MethodSummaries $summaries;

	private CallResolver $calls;

	private VendorBoundary $boundary;

	private NetteModel $nette;

	private ControlAnnotationValueTypeReader $catalog;

	private FormShapeCache $cache;

	private Parser $parser;

	private EventSenders $senders;

	private ?FieldValues $values = null;

	/** @var array<string, ShapeAnswer> */
	private array $answers = [];

	/** @var array<string, array{non-empty-list<string>|null}> */
	private array $factories = [];

	/** @var array<string, OutsideAdds> */
	private array $outside = [];

	private OpenQuestions $questions;

	private QuestionMemo $memo;

	private QuestionMemo $memoWithoutOutside;

	/** @var array<string, list<string>> question => the cycle its stored answer is one of */
	private array $storedCycles = [];

	/** @var array<string, array<string, string>> */
	private array $storedValidations = [];

	/** @var array<string, true> the values of the memo that asked for a form with its outside adds */
	private array $withOutside = [];

	private DeclarationMemo $declarations;

	/** @var array<string, array{int, ShapeAnswer, list<string>}> */
	private array $provisional = [];

	/** @var array<string, array{int, array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>}, list<string>}> */
	private array $provisionalBodies = [];

	private int $computed = 0;

	/** @var array<string, callable(): mixed> */
	private array $retries = [];

	/** @var array<string, array{string, ShapeAnswer|array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>}, array<string, string>, string}> */
	private array $cycleAnswers = [];

	/** @var array<string, true> */
	private array $completed = [];

	private bool $completing = false;

	/** @var array<string, array{ComputationClaim, string, array<string, string>|null}> question key => its claim, store key and validation */
	private array $claims = [];

	/** @var array<string, list<string>> */
	private array $cutOf = [];

	/** @var array<string, array<string, array{string, string, string}>> */
	private array $absentNamed = [];

	private AbsentSymbols $absentSymbols;

	/** @var list<string> */
	private array $rowFiles = [];

	private ?HandlerEnds $handlerEnds = null;

	private RegistrationIndex $index;

	private SubclassUniverse $subclasses;

	private ?ExpressionTypes $types;

	/** @var array<string, array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>}> */
	private array $bodies = [];

	private int $bodiesTraced = 0;

	private int $spentTraces = 0;

	private ?Finality $finality;

	private ComponentScopes $scopes;

	private bool $tracesOutside;

	private ?DeclaredOutside $declared = null;

	/**
	 * @param bool $tracesOutside whether what code outside a scope does to its forms is traced too
	 * @param list<string> $firstPartyPaths
	 * @param array<string, list<string>> $earlyTerminatingMethodCalls
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		MethodSummaries $summaries,
		ControlAnnotationValueTypeReader $catalog,
		FormShapeCache $cache,
		Parser $parser,
		RegistrationIndex $index,
		SubclassUniverse $subclasses,
		array $firstPartyPaths,
		array $earlyTerminatingMethodCalls = [],
		?ExpressionTypes $types = null,
		?OpenQuestions $questions = null,
		?Finality $finality = null,
		?AbsentSymbols $absentSymbols = null,
		?ComponentScopes $scopes = null,
		bool $tracesOutside = false
	)
	{
		$this->scopes = $scopes ?? new ComponentScopes();
		$this->tracesOutside = $tracesOutside;
		$this->finality = $finality;
		$this->types = $types;
		$this->questions = $questions ?? new OpenQuestions();
		$this->memo = new QuestionMemo($this->questions);
		$this->memoWithoutOutside = new QuestionMemo($this->questions);
		$this->declarations = new DeclarationMemo();
		$this->reflectionProvider = $reflectionProvider;
		$this->summaries = $summaries;
		$this->catalog = $catalog;
		$this->cache = $cache;
		$this->parser = $parser;
		$this->senders = new EventSenders($reflectionProvider, $parser);
		$this->index = $index;
		$this->absentSymbols = $absentSymbols
			?? new AbsentSymbols($reflectionProvider, $parser, new InstalledPackages());
		$this->subclasses = $subclasses;
		$this->calls = new CallResolver();
		$this->boundary = VendorBoundary::ofPaths($firstPartyPaths);
		$this->nette = new NetteModel($earlyTerminatingMethodCalls);
	}

	/**
	 * @param array{string, list<string>}|null $exact the class whose own methods of the names run
	 */
	private function hooks(
		?string $probedMethod = null,
		int $probedIndex = 0,
		?array $exact = null
	): FormsTraceHooks
	{
		$hooks = new FormsTraceHooks(
			$this->reflectionProvider,
			$this->nette,
			$this->catalog,
			$probedMethod,
			$probedIndex,
			$this->types,
			$this->boundary,
			new ExpressionDependencies($this->reflectionProvider, $this->cache->recorder()),
			new HierarchyOverrides($this->finality, $this->boundary, [$this->cache->recorder(), 'recordValue'], $exact),
			$this->summaries,
			$this->declarations,
		);
		$hooks->whenSpent(function (): void {
			$this->spentTraces++;
		});

		return $hooks;
	}

	/**
	 * The hooks tracing a body on its own, which hands forms to a template only where it names one.
	 *
	 * @param ClassMethod|Function_ $body
	 */
	private function bodyHooks($body): FormsTraceHooks
	{
		$hooks = $this->hooks();
		if (TemplateFormAccess::namesTemplate($body)) {
			$hooks->keepHandedResults();
		}

		return $hooks;
	}

	public function shapeOf(string $ownerClass, string $path): ShapeAnswer
	{
		$ownerClass = $this->canonical($ownerClass);

		return $this->answer(
			self::shapeKey($ownerClass, $path),
			fn (): array => $this->compute($ownerClass, $path),
			$ownerClass,
		);
	}

	public function exactShapeOf(string $ownerClass, string $name): ShapeAnswer
	{
		$ownerClass = $this->canonical($ownerClass);

		return $this->answer(
			"exact\0" . $ownerClass . "\0" . $name,
			fn (): array => $this->computeExact($ownerClass, $name),
		);
	}

	public function controlOf(string $ownerClass, string $name): ShapeAnswer
	{
		$ownerClass = $this->canonical($ownerClass);

		return $this->answer(
			"control\0" . $ownerClass . "\0" . $name,
			fn (): array => $this->computeControl($ownerClass, $name),
		);
	}

	private static function shapeKey(string $ownerClass, string $path): string
	{
		return "shape\0" . $ownerClass . "\0" . $path;
	}

	/**
	 * The form each method of the class appending the method to one of the form's events (`[$this, 'm']`) holds there
	 * once it returns, joined; one that is no component factory hands the form on (REGISTERED_OUTSIDE_FACTORY).
	 */
	public function handlerParam(string $class, string $method, int $index): ShapeAnswer
	{
		$class = $this->canonical($class);

		return $this->answer(
			"handler\0" . $class . "\0" . $method . "\0" . $index,
			fn (): array => $this->computeHandler($class, $method, $index),
		);
	}

	public function property(string $class, string $property): ShapeAnswer
	{
		$class = $this->canonical($class);

		return $this->answer(
			"property\0" . $class . "\0" . $property,
			fn (): array => $this->computeProperty($class, $property),
		);
	}

	public function factoryMethod(string $class, string $method): ShapeAnswer
	{
		$class = $this->canonical($class);

		return $this->answer(
			"factory\0" . $class . "\0" . $method,
			fn (): array => $this->computeFactoryMethod($class, $method),
		);
	}

	public function buttonForm(string $class, string $method): ShapeAnswer
	{
		$class = $this->canonical($class);

		return $this->answer(
			"button\0" . $class . "\0" . $method,
			fn (): array => $this->computeButton($class, $method),
		);
	}

	/**
	 * The methods writing into a component from outside its builder, which every form of that name asks for.
	 *
	 * @return list<string>
	 */
	public function outsideQuestions(): array
	{
		$questions = [];
		foreach ($this->index->mutatedComponents() as $name) {
			foreach ($this->index->componentMutationSites($name) as ['fact' => $fact]) {
				if ($fact->getMutatedComponent() === $name && $this->isAskedAhead($fact)) {
					$questions[implode("\0", [
						$fact->getMutatingClass(),
						$fact->getMutatingMethod(),
						$name,
						$fact->getOwnerScope() === RegistrationFact::OWNER_SELF ? 'built' : '',
					])] = true;
				}
			}
		}

		return array_keys($questions);
	}

	/**
	 * Whether the component above an add may be a form: false where the factory of the class making it declares another
	 * component, such as the control holding the form.
	 */
	private function mayMutateForm(RegistrationFact $fact): bool
	{
		$factory = 'createComponent' . ucfirst($fact->getMutatedComponent());
		if (
			$fact->getOwnerScope() !== RegistrationFact::OWNER_SELF
			|| !$this->reflectionProvider->hasClass($fact->getMutatingClass())
			|| !$this->reflectionProvider->getClass($fact->getMutatingClass())->hasNativeMethod($factory)
		) {
			return true;
		}

		$type = $this->reflectionProvider->getClass($fact->getMutatingClass())
			->getNativeMethod($factory)
			->getVariants()[0]
			->getReturnType();

		return !(new ObjectType(Container::class))->isSuperTypeOf($type)->no();
	}

	/**
	 * Whether a form certainly asks for the site: one of the class making it, one a scope does not close to it. What a
	 * form of an unknown owner asks for is computed when it asks.
	 */
	private function isAskedAhead(RegistrationFact $fact): bool
	{
		if ($fact->getBelow() !== [] && !$this->mayMutateForm($fact)) {
			return false;
		}

		if ($this->tracesOutside || $fact->getOwnerScope() === RegistrationFact::OWNER_SELF) {
			return true;
		}

		if (!$this->reflectionProvider->hasClass($fact->getMutatingClass())) {
			return false;
		}

		$mutating = $this->reflectionProvider->getClass($fact->getMutatingClass());
		$owner = $this->ownerOf($fact, $mutating);

		return $owner !== null && !$this->isClosedTo($this->reflectionProvider->getClass($owner), $mutating);
	}

	/**
	 * Whether the forms of the class do not depend on what code of the other class does: the scope tags of the class
	 * say it.
	 */
	private function isClosedTo(ClassReflection $class, ?ClassReflection $actor): bool
	{
		return !$this->tracesOutside && $this->scopes->isScope($class) && !Positions::isInside($actor, $class);
	}

	/**
	 * @param list<string> $path of the form in the component of the class
	 */
	private function withDeclaredOutside(ClassReflection $class, array $path, FormShape $shape): FormShape
	{
		if ($this->tracesOutside || !$this->scopes->isScope($class)) {
			return $shape;
		}

		$this->declared ??= new DeclaredOutside(
			$this->reflectionProvider,
			$this->scopes,
			$this->catalog,
			$this->values(),
		);

		return $this->declared->applied($class, $path, $shape);
	}

	/** Computes and stores what the method of outsideQuestions() adds. */
	public function settleOutside(string $question): void
	{
		[$className, $methodName, $name, $built] = explode("\0", $question, 4);
		$native = $this->reflectionProvider->hasClass($className)
			? $this->reflectionProvider->getClass($className)->getNativeReflection()
			: null;
		if ($native === null || !$native->hasMethod($methodName)) {
			return;
		}

		// Its own form is asked of an object built of the class, and never for what the factory itself adds.
		$factory = strtolower('createComponent' . $name);
		if (
			$built !== ''
			&& ($native->isAbstract() || !$native->hasMethod($factory) || strtolower($methodName) === $factory)
		) {
			return;
		}

		$method = $native->getMethod($methodName);
		if (!$method->isAbstract() && !$method->isStatic()) {
			$this->outsideAdds(
				$this->reflectionProvider->getClass($className),
				$method,
				$name,
				$built !== '',
				true,
			);
		}
	}

	/**
	 * The class a name stands for (an alias of the scanned code is its original); the dependency on the resolution is
	 * recorded outside the answer's memo so every reader replays it.
	 */
	private function canonical(string $class): string
	{
		$dependency = $this->subclasses->aliasDependency($class);
		if ($dependency !== null) {
			$this->cache->recorder()->recordValue($dependency[0], $dependency[1]);
		}

		return $this->subclasses->canonical($class);
	}

	public function computedAnswers(): int
	{
		return $this->computed;
	}

	/**
	 * How many traces of this process spent their budget (Composer::MAX_BODY_ENTRIES), their answers open for it.
	 */
	public function spentTraces(): int
	{
		return $this->spentTraces;
	}

	/**
	 * How many bodies local() traced in this process.
	 */
	public function tracedBodies(): int
	{
		return $this->bodiesTraced;
	}

	/**
	 * Runs the trace local(), script() and functionLocal() read for the body holding a dumpTrace() call, with the dump
	 * attached; it counts toward no statistic of this process.
	 */
	public function traceForDump(Scope $scope, DumpedTrace $trace): bool
	{
		$hooks = $this->hooks();
		$hooks->whenSpent(static function (): void {
		});
		$states = $trace->paths(
			[new PathState([], new FormsTraceState(ComponentTreeState::empty()->withParent(ValueId::ENTRY)))],
		);
		$file = $scope->getFile();
		$function = $scope->getFunction();
		if ($function instanceof MethodReflection && $scope->isInClass()) {
			$class = $scope->getClassReflection();
			$composer = new Composer(
				$this->reflectionProvider,
				$this->summaries,
				$this->calls,
				$this->boundary,
				$hooks,
				$class,
			);
			$trace->attach($composer, $hooks);
			$composer->invoke($class->getNativeReflection()->getMethod($function->getName()), $states);

			return true;
		}

		$node = $function === null
			? $this->summaries->scriptNode($file)
			: $this->summaries->functionNode($file, $function->getName());
		if ($node === null) {
			return false; // @codeCoverageIgnore a body holding an analysed call is first-party and parsed
		}

		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			Composer::freeClass($this->reflectionProvider),
		);
		$trace->attach($composer, $hooks);
		if ($function === null) {
			$composer->invokeScript($node, $file, $file, $states);
		} else {
			$composer->invokeFunction($function->getName(), $file, $node, $states);
		}

		return true;
	}

	/**
	 * The form a local holds at a read: the projection of what it holds on the paths reaching the innermost statement or
	 * call holding the read, of the method run on its own as traceMethod() runs it; kept per body in the shape store.
	 */
	public function local(string $class, string $method, string $variable, int $at): LocalAnswer
	{
		return self::localAnswer($this->bodyAnswer($class, $method), $variable, $at);
	}

	public function isFirstParty(string $file): bool
	{
		return $this->boundary->isFirstParty($file);
	}

	/**
	 * The statements a file runs at its top level, as local() answers a method's body.
	 */
	public function script(string $file, string $variable, int $at): LocalAnswer
	{
		return self::localAnswer($this->bodyAnswer("\0script", $file), $variable, $at);
	}

	public function functionLocal(string $file, string $function, string $variable, int $at): LocalAnswer
	{
		return self::localAnswer($this->bodyAnswer("\0function\0" . $file, $function), $variable, $at);
	}

	/**
	 * @param array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>} $body
	 */
	private static function localAnswer(array $body, string $variable, int $at): LocalAnswer
	{
		$read = $body['reads'][$variable][$at] ?? null;
		$rows = $body['rows'][$variable][$at] ?? null;
		$handed = [];
		foreach ($body['handed'][$variable][$at] ?? [] as $index) {
			$handed[] = $body['shapes'][$index];
		}

		return new LocalAnswer(
			$read === null ? null : $body['shapes'][$read],
			$body['dependencies'],
			isset($body['created'][$variable][$at]),
			$rows === null ? null : $body['shapes'][$rows],
			$body['controls'][$variable][$at] ?? null,
			$handed,
			isset($body['inPlace'][$variable][$at]),
		);
	}

	/**
	 * @return array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>}
	 */
	private function bodyAnswer(string $class, string $method): array
	{
		$key = $this->stratified("\0local\0" . $class . "\0" . $method);

		return $this->settled($key, fn (): array => $this->bodyAnswerOnce($key, $class, $method));
	}

	/**
	 * @return array{array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>}, bool}
	 */
	private function bodyAnswerOnce(string $key, string $class, string $method): array
	{
		if ($this->questions->ask(self::QUESTION . $key)) {
			return [['reads' => [], 'left' => [], 'shapes' => [], 'dependencies' => []], false];
		}

		if (isset($this->bodies[$key]) && !$this->isBeneathCycle(self::QUESTION . $key)) {
			$this->questions->reuse($this->cutOf[self::QUESTION . $key] ?? []);

			return [$this->bodies[$key], false];
		}

		$generation = $this->questions->generation();
		if (
			isset($this->provisionalBodies[$key])
			&& $this->provisionalBodies[$key][0] === $generation
			&& $this->questions->valid($this->provisionalBodies[$key][2])
		) {
			$this->questions->reuse($this->cutOf[self::QUESTION . $key] ?? []);
			$this->questions->taint($this->provisionalBodies[$key][2]);

			return [$this->provisionalBodies[$key][1], false];
		}

		$this->retries[self::QUESTION . $key] = $this->retry(
			$key,
			fn (): array => $this->settled($key, fn (): array => $this->bodyAnswerOnce($key, $class, $method)),
		);
		$this->questions->enter(self::QUESTION . $key);
		$validation = null;
		try {
			$body = $this->rememberedBody($key, $class, $method, $validation);
		} finally {
			$this->questions->leave();
		}

		$taint = $this->taintOfAnswer();
		$settled = $taint === [];
		$cut = $this->questions->lastCut();
		$raised = $this->questions->lastRaised();
		if ($validation !== null && $settled) {
			$this->persist(
				self::QUESTION . $key,
				self::FORMAT_VERSION . $key,
				$body,
				$validation,
				$cut,
				$key,
			);
			$body = $this->bodies[$key] ?? $body;
		}

		$this->noteCut(self::QUESTION . $key, $cut, $raised);
		if ($settled) {
			$this->bodies[$key] = $body;
		} else {
			$this->provisionalBodies[$key] = [$generation, $body, $taint];
		}

		return [$body, !$settled];
	}

	/**
	 * @param array<string, string>|null $validation
	 * @return array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>}
	 */
	private function rememberedBody(string $key, string $class, string $method, ?array &$validation): array
	{
		/** @var array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>} $value */
		$value = $this->cache->rememberValidated(
			self::FORMAT_VERSION . $key,
			function () use ($key, $class, $method, &$validation): array {
				$this->computed++;
				$this->questions->computing('forms body');
				[[$value, $files, $absent], $recorded] = $this->cache->recorder()->capture(
					function () use ($class, $method): array {
						if ($class === "\0script") {
							return $this->computeScript($method);
						}

						return strncmp($class, "\0function\0", 10) === 0
							? $this->computeFunction(substr($class, 10), $method)
							: $this->computeBody($class, $method);
					},
				);
				[$answer, $validation] = $this->kept(null, $files, $absent, $recorded);
				$this->noteValidation($key, $validation);
				$value['dependencies'] = $answer->getDependencies();

				return [$value, null];
			},
			$this->usable(self::QUESTION . $key),
			fn (): bool => $this->claim($key, self::FORMAT_VERSION . $key, false),
		);

		return $value;
	}

	/**
	 * @return array{array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>}, list<string>, list<string>}
	 */
	private function computeBody(string $className, string $methodName): array
	{
		$none = ['reads' => [], 'left' => [], 'shapes' => [], 'dependencies' => []];
		if (!$this->reflectionProvider->hasClass($className)) {
			return [$none, [], [$className]];
		}

		$class = $this->reflectionProvider->getClass($className);
		$native = $class->getNativeReflection();
		if (!$native->hasMethod($methodName)) {
			return [$none, self::ancestry($class), []];
		}

		$method = $native->getMethod($methodName);
		$file = $method->getFileName();
		$line = $method->getStartLine();
		$node = $file === false || $line === false || !$this->boundary->isFirstParty($file)
			? null
			: $this->summaries->methodNode($file, $line, $method->getName(), $method->getDeclaringClass()->getName());
		if ($file === false || $node === null) {
			return [$none, self::ancestry($class), []];
		}

		$this->bodiesTraced++;
		$positions = new BodyPositions(
			$file,
			$node->getStartFilePos(),
			$node->getStartFilePos(),
			$node->getEndFilePos(),
		);
		$hooks = $this->bodyHooks($node);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			$class,
		);
		$composer->observe($positions);
		$composer->invoke(
			$method,
			[new PathState([], new FormsTraceState(ComponentTreeState::empty()->withParent(ValueId::ENTRY)))],
		);
		$composer->observe(null);

		$answers = $this->positionAnswers($node, $positions, $hooks);
		if (self::callsAbstract($node, $class)) {
			foreach ($answers['shapes'] as $index => $shape) {
				$answers['shapes'][$index] = $shape->withUnknownReason(UnknownReason::UNFOLLOWED_CALL);
			}
		}

		$subclassFiles = [];
		if (isset($answers['handed']) && $this->templateFormsMayChange($class, $method, $subclassFiles)) {
			foreach ($answers['handed'] as $variable => $handed) {
				foreach ($handed as $at => $indexes) {
					$opened = [];
					foreach ($indexes as $index) {
						$opened[] = count($answers['shapes']);
						$answers['shapes'][] = $answers['shapes'][$index]->withUnknownReason(
							UnknownReason::UNFOLLOWED_CALL,
						);
					}

					$answers['handed'][$variable][$at] = $opened;
				}
			}
		}

		return [
			$answers,
			[
				...$composer->getReadFiles(),
				...$hooks->getReadFiles(),
				...self::ancestry($class),
				...$subclassFiles,
				...$this->takeRowFiles(),
			],
			[],
		];
	}

	/**
	 * Whether another method of the class or of a subclass may change a form the method handed to the template: the
	 * trace of the method alone does not run it.
	 *
	 * @param list<string> $files the files of the subclasses read
	 */
	private function templateFormsMayChange(
		ClassReflection $class,
		ReflectionMethod $handing,
		array &$files
	): bool
	{
		$classes = [$class];
		if (!$class->isFinalByKeyword()) {
			$this->recordSubclasses($class);
			$subclasses = $this->subclasses->concreteSubclassesOf($class) ?? [[], false];
			if ($subclasses[1]) {
				return true;
			}

			foreach ($subclasses[0] as $subclass) {
				$classes[] = $this->reflectionProvider->getClass($subclass);
				$files = array_merge($files, self::ancestry($this->reflectionProvider->getClass($subclass)));
			}
		}

		foreach ($classes as $one) {
			foreach ($one->getNativeReflection()->getMethods() as $method) {
				$file = $method->getFileName();
				$line = $method->getStartLine();
				if (
					$file === false
					|| $line === false
					|| !$this->boundary->isFirstParty($file)
					|| ($file === $handing->getFileName() && $line === $handing->getStartLine())
				) {
					continue;
				}

				$node = $this->summaries->methodNode(
					$file,
					$line,
					$method->getName(),
					$method->getDeclaringClass()->getName(),
				);
				if ($node !== null && TemplateFormAccess::mayChange($node)) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * A body run on its own runs no abstract method of its class, which a subclass implements and may add to what it is
	 * handed (as computeAbstract() opens the class's own answer).
	 */
	private static function callsAbstract(ClassMethod $node, ClassReflection $class): bool
	{
		$native = $class->getNativeReflection();

		return (new NodeFinder())->findFirst($node->stmts ?? [], static function (Node $inner) use ($native): bool {
			if ($inner instanceof MethodCall) {
				$own = $inner->var instanceof Variable && $inner->var->name === 'this';
			} elseif ($inner instanceof StaticCall) {
				$own = $inner->class instanceof Name
					&& in_array($inner->class->toLowerString(), ['self', 'static'], true);
			} else {
				return false;
			}

			return $own
				&& $inner->name instanceof Identifier
				&& $native->hasMethod($inner->name->toString())
				&& $native->getMethod($inner->name->toString())->isAbstract();
		}) !== null;
	}

	/**
	 * @return array{array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>}, list<string>, list<string>}
	 */
	private function computeScript(string $file): array
	{
		$node = $this->boundary->isFirstParty($file) ? $this->summaries->scriptNode($file) : null;
		if ($node === null) {
			return [['reads' => [], 'left' => [], 'shapes' => [], 'dependencies' => []], [$file], []];
		}

		$this->bodiesTraced++;
		$positions = new BodyPositions($file, $node->getStartFilePos(), 0, PHP_INT_MAX);
		$hooks = $this->bodyHooks($node);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			Composer::freeClass($this->reflectionProvider),
		);
		$composer->observe($positions);
		$composer->invokeScript(
			$node,
			$file,
			$file,
			[new PathState([], new FormsTraceState(ComponentTreeState::empty()->withParent(ValueId::ENTRY)))],
		);
		$composer->observe(null);

		return [
			$this->positionAnswers($node, $positions, $hooks),
			[$file, ...$composer->getReadFiles(), ...$hooks->getReadFiles(), ...$this->takeRowFiles()],
			[],
		];
	}

	/**
	 * @return array{array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>}, list<string>, list<string>}
	 */
	private function computeFunction(string $file, string $name): array
	{
		$node = $this->boundary->isFirstParty($file) ? $this->summaries->functionNode($file, $name) : null;
		if ($node === null) {
			return [['reads' => [], 'left' => [], 'shapes' => [], 'dependencies' => []], [$file], []];
		}

		$this->bodiesTraced++;
		$positions = new BodyPositions(
			$file,
			$node->getStartFilePos(),
			$node->getStartFilePos(),
			$node->getEndFilePos(),
		);
		$hooks = $this->bodyHooks($node);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			Composer::freeClass($this->reflectionProvider),
		);
		$composer->observe($positions);
		$composer->invokeFunction(
			$name,
			$file,
			$node,
			[new PathState([], new FormsTraceState(ComponentTreeState::empty()->withParent(ValueId::ENTRY)))],
		);
		$composer->observe(null);

		return [
			$this->positionAnswers($node, $positions, $hooks),
			[$file, ...$composer->getReadFiles(), ...$hooks->getReadFiles(), ...$this->takeRowFiles()],
			[],
		];
	}

	/**
	 * @param ClassMethod|Function_ $node
	 * @return array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>}
	 */
	private function positionAnswers($node, BodyPositions $positions, FormsTraceHooks $hooks): array
	{
		return $this->values()->remembering(fn (): array => $this->eachPositionAnswer($node, $positions, $hooks));
	}

	/**
	 * @param ClassMethod|Function_ $node
	 * @return array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>}
	 */
	private function eachPositionAnswer($node, BodyPositions $positions, FormsTraceHooks $hooks): array
	{
		$value = ['reads' => [], 'left' => [], 'shapes' => [], 'dependencies' => []];

		$indexes = [];
		$projected = [];
		$leftCreated = [];
		$interner = new SlotInterner();
		$keep = static function (?FormShape $shape) use (&$value, &$indexes, $interner): ?int {
			if ($shape === null) {
				return null;
			}

			try {
				$key = serialize($shape);
			} catch (Throwable $e) { // @codeCoverageIgnore an unserializable shape
				$key = 'unserializable' . count($value['shapes']); // @codeCoverageIgnore an unserializable shape
			}

			if (!isset($indexes[$key])) {
				$indexes[$key] = count($value['shapes']);
				$value['shapes'][] = $interner->shape($shape);
			}

			return $indexes[$key];
		};
		$leftRows = [];
		$leftControls = [];
		$uses = null;
		foreach (self::reads($node) as [$variable, $at, $closure]) {
			if (!isset($value['left'][$variable]) && !array_key_exists($variable, $projected)) {
				$projected[$variable] = $this->held($hooks, $positions->getLeft(), $variable);
				$left = $keep($projected[$variable][0]);
				if ($left !== null) {
					$value['left'][$variable] = $left;
					$leftRows[$variable] = $keep($projected[$variable][1]);
					$leftControls[$variable] = $projected[$variable][2];
				}
			}

			$later = $closure !== null;
			if ($closure === null) {
				[$reached, $paths] = $positions->at($at) ?? [null, []];
			} else {
				$uses ??= ClosureUses::in($node->stmts ?? []);
				[$reached, $paths, $only] = $positions->getClosures()->at($closure, $at, $variable, $uses)
					?? [null, [], false];
				$later = $reached === null
					|| self::writtenAt($reached, $at)
					|| $this->createsLazily($reached, $paths, $variable);
				if (!$later && $only) {
					$value['inPlace'][$variable][$at] = true;
				} elseif (!$later) {
					$paths = [...$paths, ...$positions->getLeft()];
				}
			}

			if ($later || ($reached !== null && self::writtenAt($reached, $at))) {
				if (isset($value['left'][$variable])) {
					$value['reads'][$variable][$at] = $value['left'][$variable];
					if (isset($leftRows[$variable])) {
						$value['rows'][$variable][$at] = $leftRows[$variable];
					}

					if (isset($leftControls[$variable])) {
						$value['controls'][$variable][$at] = $leftControls[$variable];
					}

					$leftCreated[$variable] ??= $this->createdHere($positions->getLeft(), $variable);
					if ($leftCreated[$variable]) {
						$value['created'][$variable][$at] = true;
					}
				}

				continue;
			}

			if ($reached === null || $this->createsLazily($reached, $paths, $variable)) {
				continue;
			}

			$span = $reached->getStartFilePos() . ':' . $reached->getEndFilePos() . "\0" . $variable;
			if (!array_key_exists($span, $projected)) {
				$projected[$span] = self::declaresValues($reached, $variable)
					? $projected[$variable]
					: $this->held($hooks, $paths, $variable);
			}

			$read = $keep($projected[$span][0]);
			if ($read !== null) {
				$value['reads'][$variable][$at] = $read;
				$rows = $keep($projected[$span][1]);
				if ($rows !== null) {
					$value['rows'][$variable][$at] = $rows;
				}

				if ($projected[$span][2] !== null) {
					$value['controls'][$variable][$at] = $projected[$span][2];
				}

				if ($this->createdHere($paths, $variable)) {
					$value['created'][$variable][$at] = true;
				}
			}
		}

		foreach ($positions->results() as [$call, $paths]) {
			$result = ValueId::result($call);
			[$shape, $rows, $control] = $this->held($hooks, $paths, $result);
			$read = $keep($shape);
			if ($read === null) {
				continue;
			}

			$at = $call->getEndFilePos();
			$value['reads'][FormShapes::RESULT][$at] = $read;
			$rows = $keep($rows);
			if ($rows !== null) {
				$value['rows'][FormShapes::RESULT][$at] = $rows;
			}

			if ($control !== null) {
				$value['controls'][FormShapes::RESULT][$at] = $control;
			}

			if ($this->createdHere($paths, $result)) {
				$value['created'][FormShapes::RESULT][$at] = true;
			}
		}

		foreach ($hooks->keepsHandedResults() ? HandedExpressions::in($node->stmts ?? []) : [] as $expr) {
			$handed = [];
			foreach ($this->handed($hooks, $positions, $expr) as $shape) {
				$handed[] = $keep($shape);
			}

			$handed = array_values(array_unique(array_filter($handed, 'is_int')));
			if ($handed === []) {
				continue;
			}

			if ($expr instanceof Variable) {
				assert(is_string($expr->name));
				$value['handed'][$expr->name][$expr->getStartFilePos()] = $handed;
			} else {
				$value['handed'][FormShapes::RESULT][$expr->getEndFilePos()] = $handed;
			}
		}

		return $value;
	}

	/**
	 * The forms a value handed on may be, each from there to where the body is left: what a later statement may add is
	 * in it. One the trace does not know is open and holds nothing.
	 *
	 * @param Variable|CallLike $value
	 * @return list<FormShape>
	 */
	private function handed(FormsTraceHooks $hooks, BodyPositions $positions, Expr $value): array
	{
		$left = $positions->getLeft();
		if ($value instanceof CallLike) {
			$name = HandedExpressions::name($value);
			$paths = [];
			foreach ($left as [$activation, $state]) {
				if ($state->local($activation, $name) !== []) {
					$paths[] = [$activation, $state];
				}
			}

			return $this->eachHeld($hooks, $paths, $name, []);
		}

		assert(is_string($value->name));
		[, $paths] = $positions->at($value->getStartFilePos()) ?? [null, []];

		return $this->eachHeld($hooks, $paths, $value->name, $left);
	}

	/**
	 * Each form the body created the local may hold on the paths, joined with the same form on the later ones.
	 *
	 * @param list<array{string, PathState}> $paths
	 * @param list<array{string, PathState}> $later
	 * @return list<FormShape>
	 */
	private function eachHeld(FormsTraceHooks $hooks, array $paths, string $variable, array $later): array
	{
		$held = $this->held($hooks, $paths, $variable)[0];
		if ($held === null || !$this->createdHere($paths, $variable)) {
			return [];
		}

		$at = self::joinedDomain($paths);
		$left = self::joinedDomain($later);
		$ids = [];
		$shapes = [];
		foreach ($paths as [$activation, $state]) {
			$ids += $state->local($activation, $variable);
		}

		$projection = $this->projection($hooks);
		foreach ($ids as $id => $_) {
			if ($at === null || !ValueId::isAllocation($id)) {
				$shapes[] = FormShape::empty($held->getClassName())->withUnknownReason(
					UnknownReason::UNRESOLVED_ORIGIN,
				);

				continue;
			}

			$shape = $projection->project($at, [$id => true], '');
			$shapes[] = $left === null ? $shape : $shape->joinBranch($projection->project($left, [$id => true], ''));
		}

		return $shapes;
	}

	/**
	 * @param list<array{string, PathState}> $paths
	 */
	private static function joinedDomain(array $paths): ?FormsTraceState
	{
		$joined = null;
		foreach ($paths as [, $state]) {
			$domain = $state->getDomain();
			assert($domain instanceof FormsTraceState);
			$next = $joined === null ? $domain : $joined->joinedWith($domain, '');
			assert($next instanceof FormsTraceState);
			$joined = $next;
		}

		return $joined;
	}

	/**
	 * Each read of a local of the method with its offset and the start offset of the innermost closure reading it as a
	 * captured one, null outside a closure.
	 *
	 * @param ClassMethod|Function_ $method
	 * @return list<array{string, int, int|null}>
	 */
	private static function reads($method): array
	{
		$skipped = ['this' => true];
		foreach ($method->getParams() as $param) {
			if ($param->var instanceof Variable && is_string($param->var->name)) {
				$skipped[$param->var->name] = true;
			}
		}

		$finder = new NodeFinder();
		$closures = [];
		foreach ($finder->find(
			$method->stmts ?? [],
			static fn (Node $node): bool => $node instanceof Closure || $node instanceof ArrowFunction,
		) as $closure) {
			assert($closure instanceof Closure || $closure instanceof ArrowFunction);
			$closures[] = [$closure->getStartFilePos(), $closure->getEndFilePos(), self::captured($closure)];
		}

		$reads = [];
		foreach ($finder->findInstanceOf($method->stmts ?? [], Variable::class) as $variable) {
			if (!is_string($variable->name) || isset($skipped[$variable->name])) {
				continue;
			}

			$at = $variable->getStartFilePos();
			$closure = null;
			foreach ($closures as [$start, $end, $captured]) {
				if ($start <= $at && $at <= $end) {
					if (!$captured($variable->name)) {
						continue 2;
					}

					$closure = max($closure ?? $start, $start);
				}
			}

			$reads[] = [$variable->name, $at, $closure];
		}

		return $reads;
	}

	/**
	 * Whether the closure reads the local of that name of the body it is written in: a closure's `use`, an arrow
	 * function's variable that is none of its parameters.
	 *
	 * @param Closure|ArrowFunction $closure
	 * @return callable(string): bool
	 */
	private static function captured($closure): callable
	{
		$params = [];
		foreach ($closure->getParams() as $param) {
			if ($param->var instanceof Variable && is_string($param->var->name)) {
				$params[$param->var->name] = true;
			}
		}

		if ($closure instanceof ArrowFunction) {
			return static fn (string $name): bool => !isset($params[$name]) && $name !== 'this';
		}

		$uses = [];
		foreach ($closure->uses as $use) {
			if (is_string($use->var->name)) {
				$uses[$use->var->name] = true;
			}
		}

		return static fn (string $name): bool => isset($uses[$name]) && !isset($params[$name]);
	}

	/**
	 * The offset is in the target of an assignment (`$form['x'] = $control`, the core's offsetSet() call), which the
	 * statement's own write decides.
	 */
	private static function writtenAt(?Node $node, int $at): bool
	{
		if (
			$node instanceof MethodCall
			&& $node->var instanceof Variable
			&& $node->name instanceof Identifier
			&& $node->name->toLowerString() === 'offsetset'
		) {
			return true;
		}

		return $node instanceof Expression
			&& ($node->expr instanceof Assign || $node->expr instanceof AssignRef)
			&& $node->expr->var->getStartFilePos() <= $at
			&& $at <= $node->expr->var->getEndFilePos();
	}

	/**
	 * A component read by a call on a form whose createComponent() is first-party may create the child it reads, which
	 * the form before the call does not hold.
	 *
	 * @param list<array{string, PathState}> $paths
	 */
	private function createsLazily(?Node $node, array $paths, string $variable): bool
	{
		if (
			!$node instanceof MethodCall
			|| !$node->var instanceof Variable
			|| $node->var->name !== $variable
			|| !$node->name instanceof Identifier
			|| !in_array($node->name->toLowerString(), ['getcomponent', 'offsetget'], true)
		) {
			return false;
		}

		foreach ($paths as [$activation, $state]) {
			foreach ($state->local($activation, $variable) as $id => $_) {
				if (!ValueId::isAllocation($id) || !$this->reflectionProvider->hasClass(ValueId::allocatedClass($id))) {
					continue;
				}

				$native = $this->reflectionProvider->getClass(ValueId::allocatedClass($id))->getNativeReflection();
				$file = $native->hasMethod('createComponent')
					? $native->getMethod('createComponent')->getFileName()
					: false;
				if ($file !== false && $this->boundary->isFirstParty($file)) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * A mapped type declares the values read later, so the form it is set on is the form where the body returns.
	 */
	private static function declaresValues(?Node $node, string $variable): bool
	{
		return $node instanceof MethodCall
			&& $node->var instanceof Variable
			&& $node->var->name === $variable
			&& $node->name instanceof Identifier
			&& $node->name->toLowerString() === 'setmappedtype';
	}

	/**
	 * Whether the local holds on each path only containers no container of the trace holds, or objects held below them
	 * by containers the body created: no component of the traced object, and no row of a replicator.
	 *
	 * @param list<array{string, PathState}> $paths
	 */
	private function createdHere(array $paths, string $variable): bool
	{
		foreach ($paths as [$activation, $state]) {
			$domain = $state->getDomain();
			if (!$domain instanceof FormsTraceState) {
				return false; // @codeCoverageIgnore every state of a forms trace holds a FormsTraceState
			}

			$tree = $domain->getComponentTree();
			$holders = [];
			foreach ($tree->parents() as $parent) {
				foreach ($tree->children($parent) as [$presence, $children]) {
					if ($presence === Certainty::NEVER) {
						continue;
					}

					foreach ($children as $child => $_) {
						$holders[$child][$parent] = true;
					}
				}
			}

			$queue = $state->local($activation, $variable);
			if ($queue === []) {
				return false;
			}

			$seen = [];
			while ($queue !== []) {
				$id = array_key_first($queue);
				unset($queue[$id]);
				if (isset($seen[$id])) {
					continue;
				}

				$seen[$id] = true;
				foreach ($holders[$id] ?? [] as $holder => $_) {
					if (
						!ValueId::isAllocation($holder)
						|| !$this->reflectionProvider->hasClass(ValueId::allocatedClass($holder))
						|| $this->catalog->replicatorMetaForContainerType(
							new ObjectType(ValueId::allocatedClass($holder)),
						) !== null
					) {
						return false;
					}

					$queue[$holder] = true;
				}
			}
		}

		return $paths !== [];
	}

	/**
	 * The form a local holds on the paths, null where on one of them it holds no container the trace created or may hold
	 * a component that is none, with the row its replicators build where it holds only replicators a parent holds.
	 *
	 * @param list<array{string, PathState}> $paths
	 * @return array{FormShape|null, FormShape|null, string|null}
	 */
	private function held(FormsTraceHooks $hooks, array $paths, string $variable): array
	{
		$joined = null;
		$forms = [];
		$unknown = false;
		foreach ($paths as [$activation, $state]) {
			$domain = $state->getDomain();
			if (!$domain instanceof FormsTraceState) {
				return [null, null, null]; // @codeCoverageIgnore every state of a forms trace holds a FormsTraceState
			}

			$held = false;
			$other = false;
			foreach ($state->local($activation, $variable) as $id => $_) {
				if (!ValueId::isAllocation($id) || FormShapeProjection::isAnyRow($id)) {
					$unknown = true;
				} elseif ($this->isA(ValueId::allocatedClass($id), Container::class)) {
					$forms[$id] = true;
					$held = true;
				} else {
					$other = true;
				}
			}

			if (!$held) {
				return $forms === [] ? $this->heldControl($hooks, $paths, $variable) : [null, null, null];
			}

			// An element of getComponents(): which object it is the code tells by instanceof, which PHPStan follows.
			if ($other) {
				return [null, null, null];
			}

			$next = $joined === null ? $domain : $joined->joinedWith($domain, '');
			$joined = $next instanceof FormsTraceState ? $next : null;
		}

		if ($joined === null) {
			return [null, null, null];
		}

		$projection = $this->projection($hooks);
		$shape = $projection->project($joined, $forms, '');
		if ($unknown) {
			return [$shape->joinBranch(
				FormShape::empty($shape->getClassName())->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN),
			), null, null];
		}

		return [$shape, $projection->rows($joined, $forms), null];
	}

	/**
	 * A local holding on each path only controls one container holds under one name: that container, with the name.
	 *
	 * @param list<array{string, PathState}> $paths
	 * @return array{FormShape|null, null, string|null}
	 */
	private function heldControl(FormsTraceHooks $hooks, array $paths, string $variable): array
	{
		$joined = null;
		$controls = [];
		foreach ($paths as [$activation, $state]) {
			$domain = $state->getDomain();
			$held = $state->local($activation, $variable);
			if (!$domain instanceof FormsTraceState || $held === []) {
				return [null, null, null];
			}

			foreach ($held as $id => $_) {
				if (!ValueId::isAllocation($id) || !$this->isA(ValueId::allocatedClass($id), BaseControl::class)) {
					return [null, null, null];
				}

				$controls[$id] = true;
			}

			$next = $joined === null ? $domain : $joined->joinedWith($domain, '');
			$joined = $next instanceof FormsTraceState ? $next : null;
		}

		if ($joined === null) {
			return [null, null, null]; // @codeCoverageIgnore every state of a forms trace holds a FormsTraceState
		}

		$tree = $joined->getComponentTree();
		$holder = null;
		foreach ($tree->parents() as $parent) {
			foreach ($tree->children($parent) as $key => [$presence, $children]) {
				if ($presence === Certainty::NEVER || array_intersect_key($children, $controls) === []) {
					continue;
				}

				if (
					$holder !== null
					|| array_diff_key($controls, $children) !== []
					|| !ValueId::isAllocation($parent)
				) {
					return [null, null, null];
				}

				$holder = [$parent, (string) $key];
			}
		}

		return $holder === null
			? [null, null, null]
			: [$this->projection($hooks)->project($joined, [$holder[0] => true], ''), null, $holder[1]];
	}

	public function handlerFactories(string $class, string $method): ?array
	{
		return ($this->factories[$class . "\0" . $method] ??= [$this->computeFactories($class, $method)])[0];
	}

	/**
	 * @return non-empty-list<string>|null
	 */
	private function computeFactories(string $class, string $method): ?array
	{
		if (!$this->reflectionProvider->hasClass($class)) {
			return null;
		}

		$reflection = $this->reflectionProvider->getClass($class);
		if ($reflection->isAbstract() || !$reflection->is(IContainer::class)) {
			return null;
		}

		$factories = [];
		foreach ($this->registering($reflection, $method) as $registering) {
			$factory = lcfirst(substr($registering->getName(), 15));
			if (
				strncmp($registering->getName(), 'createComponent', 15) !== 0
				|| !ComponentPath::isValidSegment($factory)
			) {
				return null;
			}

			$factories[] = $factory;
		}

		return $factories === [] ? null : $factories;
	}

	/**
	 * An answer kept for the process and across runs in the shape store, valid while the files and absent classes it
	 * depends on are unchanged.
	 *
	 * @param callable(): array{0: FormShape|null, 1: list<string>, 2: list<string>, 3?: list<string>, 4?: list<FormShape>} $compute
	 * @param string|null $joinedOver the class whose subclasses' answers are joined where it is abstract: one process
	 *   computes that answer
	 */
	private function answer(string $key, callable $compute, ?string $joinedOver = null): ShapeAnswer
	{
		$key = $this->stratified($key);

		return $this->settled($key, fn (): array => $this->answerOnce($key, $compute, $joinedOver));
	}

	/**
	 * Asks the question till its answer is settled, holding the claim taken for computing it.
	 *
	 * @template T
	 * @param callable(): array{T, bool} $attempt
	 * @return T
	 */
	private function settled(string $key, callable $attempt)
	{
		$asked = isset($this->claims[$key]);
		try {
			return $this->questions->settling($attempt, self::QUESTION . $key);
		} finally {
			if (!$asked && isset($this->claims[$key])) {
				[$claim, $storeKey, $validation] = $this->claims[$key];
				unset($this->claims[$key]);
				if ($validation !== null && !$this->cache->isKept($storeKey)) {
					$this->cache->markUnkept($storeKey, $validation);
				}

				$this->cache->release($claim);
			}
		}
	}

	/** Claims the computing of an answer where the claims held here let it, waiting for a peer computing it. */
	private function claim(string $key, string $storeKey, bool $joined): bool
	{
		$claim = isset($this->claims[$key])
			? null
			: $this->cache->claim($storeKey, $this->rankOf($key, $joined));
		if (!$claim instanceof ComputationClaim) {
			return false;
		}

		$this->claims[$key] = [$claim, $storeKey, null];

		return true;
	}

	/**
	 * @param array<string, string> $validation
	 */
	private function noteValidation(string $key, array $validation): void
	{
		if (isset($this->claims[$key])) {
			$this->claims[$key][2] = $validation;
		}
	}

	/**
	 * @return FormShapeCache::CLAIM_*
	 */
	private function rankOf(string $key, bool $joined): int
	{
		if (strncmp($key, self::WITHOUT_OUTSIDE, strlen(self::WITHOUT_OUTSIDE)) === 0) {
			return $joined
				? FormShapeCache::CLAIM_JOINED_WITHOUT_OUTSIDE
				: FormShapeCache::CLAIM_ANSWER_WITHOUT_OUTSIDE;
		}

		return $joined ? FormShapeCache::CLAIM_JOINED_ANSWER : FormShapeCache::CLAIM_ANSWER;
	}

	/**
	 * The key of a form question as asked here: beneath a trace of what a method adds from outside it is a question of
	 * its own, and what the open frame computes holds only beneath such a trace.
	 */
	private function stratified(string $key): string
	{
		return $this->isWithoutOutside() ? self::WITHOUT_OUTSIDE . $key : $key;
	}

	private function isWithoutOutside(): bool
	{
		if ($this->questions->isCut(OutsideStratum::QUESTION)) {
			$this->questions->taint([self::OUTSIDE_GUARD]);

			return true;
		}

		$this->questions->ask(OutsideStratum::QUESTION);

		return false;
	}

	/**
	 * @template T
	 * @param callable(): T $compute
	 * @return T
	 */
	private function beneathOutside(callable $compute)
	{
		$this->questions->enter(OutsideStratum::QUESTION);
		$this->questions->enterGuard(self::OUTSIDE_GUARD);
		try {
			return $compute();
		} finally {
			$this->questions->leave();
			$this->questions->leave();
		}
	}

	/**
	 * Asks again with no question open, in the stratum the question was asked in.
	 *
	 * @template T
	 * @param callable(): T $ask
	 * @return callable(): T
	 */
	private function retry(string $key, callable $ask): callable
	{
		return strncmp($key, self::WITHOUT_OUTSIDE, strlen(self::WITHOUT_OUTSIDE)) === 0
			? fn () => $this->beneathOutside($ask)
			: $ask;
	}

	/**
	 * Why the answer of the frame left last is provisional for an asker of its own stratum.
	 *
	 * @return list<string>
	 */
	private function taintOfAnswer(): array
	{
		return array_values(array_diff($this->questions->lastTaint(), [self::OUTSIDE_GUARD]));
	}

	/**
	 * A value computed beneath a trace of outside adds serves the other questions too where it asked for no form.
	 *
	 * @template T
	 * @param callable(): T $compute
	 * @return T
	 */
	private function remembered(string $key, callable $compute)
	{
		[$memo, $other] = $this->questions->isCut(OutsideStratum::QUESTION)
			? [$this->memoWithoutOutside, $this->memo]
			: [$this->memo, $this->memoWithoutOutside];
		$recorder = $this->cache->recorder();
		[$found, $kept] = $other->take($key);
		if ($found) {
			$recorder->replay($kept[1]);

			return $kept[0];
		}

		[$value, $recorded] = $memo->remember($key, function () use ($key, $compute, $recorder): array {
			$this->questions->enter(self::STRATUM, false);
			try {
				return $recorder->capture($compute);
			} finally {
				[, $consulted] = $this->questions->leave();
				foreach ($consulted as $question => $_) {
					$this->questions->ask($question);
				}

				if (isset($consulted[OutsideStratum::QUESTION])) {
					$this->withOutside[$key] = true;
				}
			}
		});
		if (isset($this->withOutside[$key]) && !$this->questions->isCut(OutsideStratum::QUESTION)) {
			$this->questions->ask(OutsideStratum::QUESTION);
		}

		$recorder->replay($recorded);

		return $value;
	}

	/**
	 * @param callable(): array{0: FormShape|null, 1: list<string>, 2: list<string>, 3?: list<string>, 4?: list<FormShape>} $compute
	 * @return array{ShapeAnswer, bool}
	 */
	private function answerOnce(string $key, callable $compute, ?string $joinedOver): array
	{
		if ($this->questions->ask(self::QUESTION . $key)) {
			return [new ShapeAnswer(FormShape::empty(null)->withUnknownReason(UnknownReason::CYCLE), [], []), false];
		}

		if (isset($this->answers[$key]) && !$this->isBeneathCycle(self::QUESTION . $key)) {
			$this->questions->reuse($this->cutOf[self::QUESTION . $key] ?? []);

			return [$this->answers[$key], false];
		}

		$generation = $this->questions->generation();
		if (
			isset($this->provisional[$key])
			&& $this->provisional[$key][0] === $generation
			&& $this->questions->valid($this->provisional[$key][2])
		) {
			$this->questions->reuse($this->cutOf[self::QUESTION . $key] ?? []);
			$this->questions->taint($this->provisional[$key][2]);

			return [$this->provisional[$key][1], false];
		}

		$this->retries[self::QUESTION . $key] = $this->retry(
			$key,
			fn (): ShapeAnswer => $this->settled(
				$key,
				fn (): array => $this->answerOnce($key, $compute, $joinedOver),
			),
		);
		$this->questions->enter(self::QUESTION . $key);
		$storeKey = self::FORMAT_VERSION . "\0" . $key;
		$validation = null;
		try {
			$answer = $this->cache->rememberValidated(
				$storeKey,
				function () use ($key, $compute, &$validation): array {
					$this->computed++;
					$this->questions->computing('forms answer');
					[$computed, $recorded] = $this->cache->recorder()->capture($compute);
					[$answer, $validation] = $this->kept(
						$computed[0],
						$computed[1],
						$computed[2],
						$recorded,
						$computed[3] ?? [],
						$computed[4] ?? [],
					);
					$this->noteValidation($key, $validation);

					return [$answer, null];
				},
				$this->usable(self::QUESTION . $key),
				fn (): bool => $this->claim(
					$key,
					$storeKey,
					$joinedOver !== null && $this->isAbstract($joinedOver),
				),
			);
		} finally {
			$this->questions->leave();
		}

		$taint = $this->taintOfAnswer();
		$settled = $taint === [];
		$cut = $this->questions->lastCut();
		$raised = $this->questions->lastRaised();
		assert($answer instanceof ShapeAnswer);
		if ($validation !== null && $settled) {
			$this->persist(self::QUESTION . $key, $storeKey, $answer, $validation, $cut, $key);
			$answer = $this->answers[$key] ?? $answer;
		}

		$this->noteCut(self::QUESTION . $key, $cut, $raised);

		if ($settled) {
			return [$this->answers[$key] = $answer, false];
		}

		$this->provisional[$key] = [$generation, $answer, $taint];

		return [$answer, true];
	}

	/**
	 * Stores an answer whose value is the same whoever asked first: one computed with no question cut but itself, or the
	 * answers of a whole cycle once each member has one computed with only the other questions of the cycle cut.
	 *
	 * @param ShapeAnswer|array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>} $value
	 * @param array<string, string> $validation
	 * @param list<string> $cut
	 */
	private function persist(
		string $question,
		string $storeKey,
		$value,
		array $validation,
		array $cut,
		string $key
	): void
	{
		$others = [];
		foreach ($cut as $cutQuestion) {
			if ($cutQuestion !== $question) {
				$others[] = $cutQuestion;
			}
		}

		$members = $this->questions->cycleMembers($question);
		if ($others === [] && $members === [$question]) {
			$this->cache->storeValidated($storeKey, $value, $validation);

			return;
		}

		foreach ($others as $other) {
			if (!in_array($other, $members, true)) {
				return;
			}
		}

		$this->cycleAnswers[$question] = [$storeKey, $value, $validation, $key];
		if (!$this->completing) {
			$this->completeCycle($question);
		}
	}

	/**
	 * Whether a stored answer may be given here: not beneath another question of its cycle, where it is cut.
	 *
	 * @return callable(list<string>, array<string, string>): bool the cycle and the validation stored with the answer
	 */
	private function usable(string $question): callable
	{
		return function (array $cycle, array $validation) use ($question): bool {
			$this->storedCycles[$question] = $cycle;
			if ($this->isBeneathCycle($question)) {
				return false;
			}

			if ($cycle !== []) {
				$this->storedValidations[$question] = $validation;
				QuestionCycles::know($this->questions, $cycle);
			}

			return true;
		};
	}

	/**
	 * A member of a cycle being completed whose answer was read from the store.
	 *
	 * @return array{string, ShapeAnswer|array{reads: array<string, array<int, int>>, created?: array<string, array<int, true>>, inPlace?: array<string, array<int, true>>, rows?: array<string, array<int, int>>, controls?: array<string, array<int, string>>, handed?: array<string, array<int, list<int>>>, left: array<string, int>, shapes: list<FormShape>, dependencies: array<string, string>}, array<string, string>, string}|null
	 */
	private function storedMember(string $question): ?array
	{
		if (!isset($this->storedValidations[$question])) {
			return null;
		}

		$key = substr($question, strlen(self::QUESTION));
		if (isset($this->bodies[$key])) {
			return [self::FORMAT_VERSION . $key, $this->bodies[$key], $this->storedValidations[$question], $key];
		}

		return isset($this->answers[$key])
			? [self::FORMAT_VERSION . "\0" . $key, $this->answers[$key], $this->storedValidations[$question], $key]
			: null;
	}

	private function isBeneathCycle(string $question): bool
	{
		// Of a cycle known here ask() has told: it cuts the question beneath every member.
		$unknown = array_diff($this->storedCycles[$question] ?? [], $this->questions->cycleMembers($question));
		foreach ($unknown as $member) {
			if ($this->questions->isCut($member)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * What the question's answer was computed with cut, other than itself, for the frames reusing it: none for a member of
	 * a completed cycle.
	 *
	 * @param list<string> $cut
	 * @param list<string> $raised
	 */
	private function noteCut(string $question, array $cut, array $raised): void
	{
		$others = [];
		foreach ($cut as $key) {
			if ($key !== $question) {
				$others[] = $key;
			}
		}

		if (isset($this->completed[$question])) {
			unset($this->cutOf[$question]);
			$this->questions->absorb(array_values(array_intersect($others, $raised)));

			return;
		}

		if ($others === []) {
			unset($this->cutOf[$question]);
		} else {
			$this->cutOf[$question] = $others;
		}

		$this->questions->reuse($others);
	}

	private function completeCycle(string $question): void
	{
		$this->completing = true;
		$frames = $this->cache->recorder()->detachFrames();
		try {
			$this->questions->detached(function () use ($question): void {
				$tried = [];
				do {
					$asked = false;
					foreach ($this->questions->cycleMembers($question) as $member) {
						if (
							isset($this->cycleAnswers[$member])
							|| isset($tried[$member])
							|| !isset($this->retries[$member])
						) {
							continue;
						}

						$tried[$member] = $asked = true;
						($this->retries[$member])();
					}
				} while ($asked);
			});
		} finally {
			$this->cache->recorder()->restoreFrames($frames);
			$this->completing = false;
		}

		$members = $this->questions->cycleMembers($question);
		$validation = [];
		$dependencies = [];
		foreach ($members as $member) {
			$answer = $this->cycleAnswers[$member] ?? $this->storedMember($member);
			if ($answer === null) {
				return;
			}

			$this->cycleAnswers[$member] = $answer;
			$value = $this->cycleAnswers[$member][1];
			$validation += $this->cycleAnswers[$member][2];
			$dependencies += $value instanceof ShapeAnswer ? $value->getDependencies() : $value['dependencies'];
		}

		ksort($validation);
		ksort($dependencies);
		foreach ($members as $member) {
			[$storeKey, $value, , $key] = $this->cycleAnswers[$member];
			unset($this->cycleAnswers[$member]);
			if ($value instanceof ShapeAnswer) {
				$value = $this->answers[$key] = new ShapeAnswer(
					$value->getShape(),
					$value->getReadFiles(),
					$dependencies,
					$value->getHandedPaths(),
					$value->getForms(),
				);
			} else {
				$value['dependencies'] = $dependencies;
				$this->bodies[$key] = $value;
			}

			$this->cache->storeValidated($storeKey, $value, $validation, $members);
			$this->storedCycles[$member] = $members;
			$this->completed[$member] = true;
			unset($this->cutOf[$member]);
		}
	}

	/**
	 * @param list<string> $files
	 * @param list<string> $absent
	 * @param array<string, string> $recorded
	 * @param list<string> $handedPaths
	 * @param list<FormShape> $forms
	 * @return array{ShapeAnswer, array<string, string>}
	 */
	private function kept(
		?FormShape $shape,
		array $files,
		array $absent,
		array $recorded,
		array $handedPaths = [],
		array $forms = []
	): array
	{
		$recorder = $this->cache->recorder();
		$firstParty = $this->firstParty($files);
		$dependencies = $recorded;
		foreach ($firstParty as $file) {
			$hash = $recorder->hash($file);
			if ($hash !== null) {
				$dependencies[$file] = $hash;
			}
		}

		foreach ($firstParty as $file) {
			foreach ($this->absentNamed($file) as [$extension, $key, $value]) {
				$dependencies[DependencyRecorder::valueDependencyKey(
					$extension,
					$key,
				)] = $value;
			}
		}

		foreach ($absent as $className) {
			$dependencies[DependencyRecorder::absentClassDependencyKey($className)] = '';
		}

		ksort($dependencies);
		$validation = $dependencies;
		foreach ($files as $file) {
			$hash = $recorder->hash($file);
			if ($hash !== null) {
				$validation[$file] = $hash;
			}
		}

		ksort($validation);

		return [
			new ShapeAnswer(
				$shape === null ? null : TypeCanonicalizer::canonicalizeShape($shape),
				$firstParty,
				$dependencies,
				$handedPaths,
				array_map([TypeCanonicalizer::class, 'canonicalizeShape'], $forms),
			),
			$validation,
		];
	}

	/**
	 * The symbols a read file names that do not exist: the trace leaves such a value unknown, and the answer moves once
	 * one does.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	private function absentNamed(string $file): array
	{
		if (isset($this->absentNamed[$file])) {
			return $this->absentNamed[$file];
		}

		$this->cache->recorder()->record($file);

		return $this->absentNamed[$file] = $this->absentSymbols->among($this->index->symbolsNamedIn($file));
	}

	/**
	 * @return array{0: FormShape|null, 1: list<string>, 2: list<string>, 3?: list<string>}
	 */
	private function computeHandler(string $class, string $method, int $index): array
	{
		if (!$this->reflectionProvider->hasClass($class)) {
			return [null, [], [$class]];
		}

		$reflection = $this->reflectionProvider->getClass($class);
		$files = self::ancestry($reflection);
		if ($reflection->isAbstract()) {
			return $this->abstractHandler($reflection, $method, $index, $files);
		}

		$shape = null;
		foreach ($this->handlerSeeds($reflection, $method)[0] as [$state, $hooks, $read, $bound, $factory]) {
			$registered = [];
			foreach ($bound[$index] ?? [] as $id => $_) {
				if (
					$id === ValueId::UNKNOWN
					|| ($id === ValueId::ENTRY ? $reflection->is(Container::class) : (
						ValueId::isAllocation($id) && $this->isA(ValueId::allocatedClass($id), Container::class)
					))
				) {
					$registered[$id] = true;
				}
			}

			if ($registered === []) {
				continue;
			}

			$unknown = isset($registered[ValueId::UNKNOWN]);
			unset($registered[ValueId::UNKNOWN]);
			$form = $registered === []
				? FormShape::empty(null)->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN)
				: $this->projection($hooks)->project($state, $registered, $reflection->getName());
			if ($unknown && $registered !== []) {
				$form = $form->joinBranch(
					FormShape::empty($form->getClassName())->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN),
				);
			}

			if ($factory === null) {
				$form = $form->withNameReason(UnknownReason::REGISTERED_OUTSIDE_FACTORY);
			} else {
				[$form, $outside] = $this->withOutsideAdds($reflection, $factory, $form);
				$files = array_merge($files, $outside);
			}

			$shape = $shape === null ? $form : $shape->joinBranch($form);
			$files = array_merge($files, $read, $this->takeRowFiles());
		}

		if ($shape === null) {
			[$shape, $read, $paths] = $this->handedByCall($reflection, $method, $index);

			return [$shape, array_merge($files, $read), [], $paths];
		}

		return [$shape, $files, []];
	}

	/**
	 * Each method of the class appending the method to an event (`[$this, 'm']`, `$this->m(...)`) traced, with the objects
	 * it is appended to per parameter position and the factory's component name; whether every such method was seen.
	 *
	 * @return array{list<array{FormsTraceState, FormsTraceHooks, list<string>, array<int, array<string, true>>, string|null}>, bool}
	 */
	private function handlerSeeds(ClassReflection $reflection, string $method): array
	{
		return $this->remembered(
			"\0seeds\0" . $reflection->getName() . "\0" . $method,
			fn (): array => $this->computeSeeds($reflection, $method),
		);
	}

	/**
	 * @return array{list<array{FormsTraceState, FormsTraceHooks, list<string>, array<int, array<string, true>>, string|null}>, bool}
	 */
	private function computeSeeds(ClassReflection $reflection, string $method): array
	{
		$seeds = [];
		$complete = true;
		$native = $reflection->getNativeReflection();
		foreach ($this->registering($reflection, $method) as $registering) {
			$factory = strncmp($registering->getName(), 'createComponent', 15) === 0 && $reflection->is(
				IContainer::class,
			)
				? lcfirst(substr($registering->getName(), 15))
				: null;
			$factory = $factory !== null && ComponentPath::isValidSegment($factory) ? $factory : null;
			$trace = $factory !== null
				? $this->trace($reflection, [$factory])
				: $this->traceMethod($reflection, $registering);
			if ($trace === null) {
				$complete = false;

				continue;
			}

			[$state, $hooks, $read] = $trace;
			$bound = [];
			foreach ($state->getRecords() as $id => $record) {
				foreach ($record->getHandlers() as $event => $handlers) {
					if (
						isset($handlers[$method . FormsTraceHooks::PARTIALLY_APPLIED])
						&& $native->hasMethod($method)
					) {
						foreach (array_keys($native->getMethod($method)->getParameters()) as $position) {
							$bound[$position][ValueId::UNKNOWN] = true;
						}
					}

					if (!isset($handlers[$method])) {
						continue;
					}

					if ($id === ValueId::UNKNOWN) {
						$positions = in_array($event, self::FORM_EVENTS, true) ? [0] : [];
					} else {
						$class = $id === ValueId::ENTRY
							? $reflection->getName()
							: (ValueId::isAllocation($id) ? ValueId::allocatedClass($id) : null);
						$positions = $class === null || !$native->hasMethod($method)
							? []
							: $this->senders->handlerPositions($class, $event, $native->getMethod($method));
						if ($class !== null) {
							$read = array_merge($read, $this->senders->readFiles($class, $event));
						}
					}

					foreach ($positions as $position) {
						$bound[$position][$id] = true;
					}
				}
			}

			if ($bound === []) {
				$complete = false;

				continue;
			}

			ksort($bound);
			$seeds[] = [$state, $hooks, $read, $bound, $factory];
		}

		return [$seeds, $complete];
	}

	/**
	 * The form of each createComponent<Name>() factory of the class holding a button whose `onClick` the method is
	 * appended to, joined; null where no factory's form holds one.
	 *
	 * @return array{FormShape|null, list<string>, list<string>}
	 */
	private function computeButton(string $class, string $method): array
	{
		if (!$this->reflectionProvider->hasClass($class)) {
			return [null, [], [$class]];
		}

		$reflection = $this->reflectionProvider->getClass($class);
		$files = self::ancestry($reflection);
		if ($reflection->isAbstract() || !$reflection->is(IContainer::class)) {
			return [null, $files, []];
		}

		$shape = null;
		foreach ($this->registering($reflection, $method) as $registering) {
			$factory = lcfirst(substr($registering->getName(), 15));
			if (
				strncmp($registering->getName(), 'createComponent', 15) !== 0
				|| !ComponentPath::isValidSegment($factory)
			) {
				continue;
			}

			$trace = $this->trace($reflection, [$factory]);
			if ($trace === null) {
				continue;
			}

			[$state, $hooks, $read] = $trace;
			$clicked = false;
			foreach ($state->getRecords() as $record) {
				$handlers = $record->getHandlers()['onClick'] ?? [];
				$clicked = $clicked
					|| isset($handlers[$method])
					|| isset($handlers[$method . FormsTraceHooks::PARTIALLY_APPLIED]);
			}

			$forms = [];
			foreach ($state->getComponentTree()->held(ValueId::ENTRY, $factory) as $id => $_) {
				if (ValueId::isAllocation($id) && $this->isA(ValueId::allocatedClass($id), Form::class)) {
					$forms[$id] = true;
				}
			}

			if (!$clicked || $forms === []) {
				continue;
			}

			[$form, $outside] = $this->withOutsideAdds(
				$reflection,
				$factory,
				$this->projection($hooks)->project($state, $forms, $reflection->getName()),
			);
			$shape = $shape === null ? $form : $shape->joinBranch($form);
			$files = array_merge($files, $read, $outside, $this->takeRowFiles());
		}

		return [$shape, $files, []];
	}

	/**
	 * The form a method is handed by the calls on `$this` of its class (`$this->render($this['form'])`), traced up the
	 * private callers to the end of the calling method; open for other classes' calls where the method is not private.
	 *
	 * @return array{FormShape|null, list<string>, list<string>}
	 */
	private function handedByCall(ClassReflection $class, string $method, int $index): array
	{
		[$callers, $named, $private] = $this->callGraph($class);
		$target = strtolower($method);
		if (!isset($private[$target])) {
			return [null, [], []];
		}

		if (isset($named[$target])) {
			return [null, [], []];
		}

		$exposed = !$private[$target]
			&& !(
				$class->getNativeReflection()->getMethod($method)->isProtected()
				&& $this->notExtended($class)
			);

		$roots = [];
		$seen = [$target => true];
		$queue = [$target];
		while ($queue !== []) {
			$callee = array_pop($queue);
			foreach ($callers[$callee] ?? [] as $caller => $_) {
				if (isset($seen[$caller])) {
					continue;
				}

				$seen[$caller] = true;
				if (!$private[$caller] || isset($named[$caller])) {
					[$seeds, $complete] = $this->handlerSeeds(
						$class,
						$class->getNativeReflection()->getMethod($caller)->getName(),
					);
					if ($seeds !== [] && ($complete || !$private[$caller])) {
						$roots[] = [$caller, $seeds, !$complete];
						$queue[] = $caller;

						continue;
					}
				}

				if (!$private[$caller]) {
					$roots[] = [$caller, [], true];

					continue;
				}

				if (isset($named[$caller])) {
					return [null, [], []];
				}

				$queue[] = $caller;
			}
		}

		$shape = null;
		$files = [];
		$probes = [];
		$paths = [];
		$everyHeld = true;
		foreach ($roots as [$root, $seeds, $unbound]) {
			$reflection = $class->getNativeReflection()->getMethod($root);
			if ($unbound) {
				$probes[] = [$this->probe($class, $reflection, $method, $index), false];
			}

			foreach ($seeds as [$seed, , $seedRead, $bound, $factory]) {
				$files = array_merge($files, $seedRead);
				$probes[] = [$this->probe($class, $reflection, $method, $index, $seed, $bound), $factory === null];
			}
		}

		foreach ($probes as [[$probed, $ends, $hooks, $read], $outsideFactory]) {
			$files = array_merge($files, $read);
			foreach ($probed as [$state, $ids]) {
				$forms = [];
				$unknown = false;
				foreach ($ids as $id => $_) {
					if ($id === ValueId::ENTRY ? $class->is(Container::class) : (
						ValueId::isAllocation($id) && $this->isA(ValueId::allocatedClass($id), Container::class)
					)) {
						$forms[$id] = true;
					} else {
						$unknown = true;
					}
				}

				if ($forms === []) {
					$everyHeld = false;
					$form = FormShape::empty(null)->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN);
				} else {
					$placed = [];
					$form = $this->projection($hooks)->project($state, $forms, $class->getName());
					foreach ($ends as $end) {
						if ($this->tracksAll($end, $forms)) {
							$form = $form->withLaterAdds(
								$this->projection($hooks)->project($end, $forms, $class->getName()),
							);
						}
					}

					foreach ($state->getComponentTree()->children(ValueId::ENTRY) as $name => [$_, $held]) {
						if (
							array_intersect_key($held, $forms) !== []
							&& ComponentPath::isValidSegment((string) $name)
						) {
							[$form, $outside] = $this->withOutsideAdds($class, (string) $name, $form);
							$files = array_merge($files, $outside);
							$paths[(string) $name] = true;
							$placed += array_intersect_key($forms, $held);
						}
					}

					$everyHeld = $everyHeld && !$unknown && count($placed) === count($forms);
				}

				if ($unknown && $forms !== []) {
					$form = $form->joinBranch(
						FormShape::empty($form->getClassName())->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN),
					);
				}

				if ($outsideFactory) {
					$form = $form->withNameReason(UnknownReason::REGISTERED_OUTSIDE_FACTORY);
				}

				$shape = $shape === null ? $form : $shape->joinBranch($form);
			}
		}

		$files = array_merge($files, $this->takeRowFiles());

		return [
			$exposed && $shape !== null ? $shape->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN) : $shape,
			$files,
			$everyHeld && $shape !== null ? array_map('strval', array_keys($paths)) : [],
		];
	}

	/**
	 * @param non-empty-array<string, true> $ids
	 */
	private function tracksAll(FormsTraceState $state, array $ids): bool
	{
		foreach ($ids as $id => $_) {
			if ($id !== ValueId::ENTRY && !$state->getComponentTree()->tracks($id)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The class is final, or no scanned subclass of the closed project extends it (Finality), so code of the class's own
	 * hierarchy alone calls its protected methods and writes its protected properties; the answer's dependency recorded.
	 */
	private function notExtended(ClassReflection $class): bool
	{
		if ($class->isFinalByKeyword()) {
			return true;
		}

		if ($this->finality === null || !$this->finality->isClosedProject()) {
			return false;
		}

		$dependency = $this->finality->dependency($class, $class->getFileName());
		if ($dependency !== null) {
			$this->cache->recorder()->recordValue($dependency[0], $dependency[1]);
		}

		return $this->finality->ofClass($class, $class->getFileName())->isFinal();
	}

	/**
	 * Whether code of a subclass may change what the protected property holds: in an open project an abstract class's
	 * only, in a closed one a scanned subclass accessing the property, or any where the class hierarchy index fails.
	 */
	private function subclassMayAccess(ClassReflection $class, string $property): bool
	{
		if ($class->isFinalByKeyword()) {
			return false;
		}

		if ($this->finality === null) {
			return true;
		}

		if (!$this->finality->isClosedProject()) {
			return $class->isAbstract();
		}

		$dependency = $this->finality->dependency($class, $class->getFileName(), true);
		if ($dependency !== null) {
			$this->cache->recorder()->recordValue($dependency[0], $dependency[1]);
		}

		return $this->finality->accessorsOf($class, $property, $class->getFileName()) !== [];
	}

	/**
	 * Per method of the class read from first-party code (lowercased): the methods calling it on `$this`, the methods
	 * named as a callable (`[$this, 'm']`, `$this->m(...)`), and whether each is private.
	 *
	 * @return array{array<string, array<string, true>>, array<string, true>, array<string, bool>}
	 */
	private function callGraph(ClassReflection $class): array
	{
		$callers = [];
		$named = [];
		$private = [];
		foreach ($class->getNativeReflection()->getMethods() as $method) {
			$file = $method->getFileName();
			$line = $method->getStartLine();
			$name = strtolower($method->getName());
			$private[$name] = $method->isPrivate();
			if ($method->isAbstract() || $file === false || $line === false || !$this->boundary->isFirstParty($file)) {
				continue;
			}

			$node = $this->summaries->methodNode(
				$file,
				$line,
				$method->getName(),
				$method->getDeclaringClass()->getName(),
			);
			foreach ((new NodeFinder())->find(
				$node === null ? [] : $node->stmts ?? [],
				static fn (Node $inner): bool => $inner instanceof MethodCall || $inner instanceof Array_,
			) as $inner) {
				if (
					$inner instanceof Array_
					&& count($inner->items) === 2
					&& $inner->items[1]->value instanceof String_
				) {
					$named[strtolower($inner->items[1]->value->value)] = true;
				} elseif (
					$inner instanceof MethodCall
					&& $inner->var instanceof Variable
					&& $inner->var->name === 'this'
					&& $inner->name instanceof Identifier
				) {
					if ($inner->isPartialFunctionApplication()) {
						$named[$inner->name->toLowerString()] = true;
					} else {
						$callers[$inner->name->toLowerString()][$name] = true;
					}
				}
			}
		}

		return [$callers, $named, $private];
	}

	/**
	 * @param array<int, array<string, true>> $bound
	 * @return array{list<array{FormsTraceState, array<string, true>}>, list<FormsTraceState>, FormsTraceHooks, list<string>}
	 */
	private function probe(
		ClassReflection $class,
		ReflectionMethod $root,
		string $method,
		int $index,
		?FormsTraceState $seed = null,
		array $bound = []
	): array
	{
		$hooks = $this->hooks($method, $index);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			$class,
		);
		if ($seed !== null) {
			$flow = $composer->invokeBound($root, $bound, [new PathState([], $seed)]);

			return [
				$flow === null ? [] : $hooks->getProbed(),
				$flow === null ? [] : self::endsOf($flow),
				$hooks,
				[...$composer->getReadFiles(), ...$hooks->getReadFiles(), ...self::ancestry($class)],
			];
		}

		$states = [new PathState([], new FormsTraceState(ComponentTreeState::empty()->withParent(ValueId::ENTRY)))];
		$constructor = $class->getNativeReflection()->getConstructor();
		if ($constructor !== null && $constructor->getName() !== $root->getName()) {
			$flow = $composer->invoke($constructor, $states);
			$states = array_merge($flow->states(Flow::NEXT), $flow->states(Flow::RETURN));
		}

		$later = [];
		foreach ($states as $state) {
			$domain = $state->getDomain();
			if ($domain instanceof FormsTraceState) {
				$later[] = $state->withDomain($domain->withComponentTree(
					$domain->getComponentTree()->withOpened(ValueId::ENTRY, ComponentTreeState::LATER),
				));
			}
		}

		$flow = $composer->invoke($root, $later);

		return [
			$hooks->getProbed(),
			self::endsOf($flow),
			$hooks,
			[...$composer->getReadFiles(), ...$hooks->getReadFiles(), ...self::ancestry($class)],
		];
	}

	/**
	 * @return list<FormsTraceState>
	 */
	private static function endsOf(Flow $flow): array
	{
		$ends = [];
		foreach ($flow->buckets() as $bucket) {
			foreach ($flow->states($bucket) as $end) {
				$domain = $end->getDomain();
				if ($domain instanceof FormsTraceState) {
					$ends[] = $domain;
				}
			}
		}

		return $ends;
	}

	/**
	 * @return list<ReflectionMethod>
	 */
	private function registering(ClassReflection $class, string $handler): array
	{
		$methods = [];
		foreach ($class->getNativeReflection()->getMethods() as $method) {
			$file = $method->getFileName();
			$line = $method->getStartLine();
			if ($method->isAbstract() || $file === false || $line === false || !$this->boundary->isFirstParty($file)) {
				continue;
			}

			$node = $this->summaries->methodNode(
				$file,
				$line,
				$method->getName(),
				$method->getDeclaringClass()->getName(),
			);
			if ($node === null) {
				continue;
			}

			$names = (new NodeFinder())->findFirst(
				$node->stmts ?? [],
				static function (Node $inner) use ($handler): bool {
					if ($inner instanceof Array_ && count($inner->items) === 2) {
						return $inner->items[1]->value instanceof String_ && $inner->items[1]->value->value === $handler;
					}

					return $inner instanceof MethodCall
						&& $inner->isPartialFunctionApplication()
						&& $inner->name instanceof Identifier
						&& $inner->name->toString() === $handler;
				},
			);
			if ($names !== null) {
				$methods[] = $method;
			}
		}

		return $methods;
	}

	/**
	 * @return array{FormsTraceState, FormsTraceHooks, list<string>}|null
	 */
	private function traceMethod(
		ClassReflection $class,
		ReflectionMethod $method,
		bool $leaving = false,
		?string $built = null
	): ?array
	{
		$key = $class->getName() . "\0::" . $method->getName() . ($leaving ? "\0throwing" : '')
			. ($built === null ? '' : "\0built:" . $built);

		return $this->remembered(
			"\0trace\0" . $key,
			fn (): ?array => $this->traceMethodNow($class, $method, $leaving, $built),
		);
	}

	/**
	 * @return array{FormsTraceState, FormsTraceHooks, list<string>}|null
	 */
	private function traceMethodNow(
		ClassReflection $class,
		ReflectionMethod $method,
		bool $leaving,
		?string $built
	): ?array
	{
		// A method run on an instance whose component the trace built starts with it built: its read of the component
		// does not run the factory again.
		$seed = $built === null ? null : $this->trace($class, [$built]);

		$hooks = $this->hooks();
		if ($leaving) {
			$hooks->getAdds()->standIn();
		}

		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			$class,
		);
		$flow = $composer->invoke(
			$method,
			[new PathState(
				[],
				$seed === null
					? new FormsTraceState(ComponentTreeState::empty()->withParent(ValueId::ENTRY))
					: $seed[0],
			)],
		);
		$left = [];
		foreach ($leaving ? $flow->buckets() : [Flow::NEXT, Flow::RETURN] as $bucket) {
			$left = array_merge($left, $flow->states($bucket));
		}

		$joined = self::joined($left);

		return $joined === null
			? null
			: [$joined, $hooks, [...$composer->getReadFiles(), ...$hooks->getReadFiles(), ...($seed[2] ?? [])]];
	}

	/**
	 * What the sites outside the builder add to the component of that name of an instance of the class, each name
	 * possibly there and each site an arm of its own, joined; a site the trace cannot follow opens the shape.
	 *
	 * @return array{FormShape, list<string>}
	 */
	private function withOutsideAdds(ClassReflection $class, string $name, FormShape $shape): array
	{
		$key = InterproceduralShapeKey::forComponentMutation($name);
		$recorder = $this->cache->recorder();
		if ($recorder->hasActiveFrame()) {
			$recorder->recordFingerprint($key, $this->index->fingerprint($key));
		}

		$files = [];
		$open = [];
		$sites = [];
		$laters = null;
		$handedLaters = null;
		$handed = [];
		$adding = [];
		$entries = [];
		foreach ($this->index->componentMutationSites($name) as $entry) {
			$fact = $entry['fact'];
			if (!$this->hasGetters($class, $fact)) {
				continue;
			}

			if ($fact->getConstant() !== null) {
				$isOfClass = $class->is($fact->getMutatingClass()) || $this->isA(
					$fact->getMutatingClass(),
					$class->getName(),
				);
				$names = $isOfClass
					? WrittenNames::resolve(
						$fact->getConstant(),
						$fact->getMutatingClass(),
						$this->reflectionProvider,
					)
					: null;
				if ($names === null) {
					continue;
				}

				if ($names[1] !== null) {
					$files[] = $names[1];
				}

				if (!in_array($name, $names[0], true)) {
					continue;
				}

				$fact = $fact->named($name);
				$entry['fact'] = $fact;
			}

			$entries[] = $entry;
			if ($fact->isItemsMutation()) {
				continue;
			}

			$site = $fact->getMutatingClass() . '::' . strtolower($fact->getMutatingMethod());
			$adding[$site][implode('-', $fact->getBelow())] = $fact->getBelow();
			if (!$fact->isDirectMutation() && $fact->getMutatedComponent() === $name) {
				$handed[$site][implode('-', $fact->getBelow())] = $fact->getBelow();
			}
		}

		foreach ($entries as $entry) {
			$fact = $entry['fact'];
			$mutating = $fact->getMutatingClass();
			$actor = $this->reflectionProvider->hasClass($mutating)
				? $this->reflectionProvider->getClass($mutating)
				: null;
			if ($this->isClosedTo($class, $actor)) {
				continue;
			}

			$files[] = $entry['file'];
			$methodName = $fact->getMutatingMethod();
			$adds = array_values($adding[$mutating . '::' . strtolower($methodName)] ?? []);
			if ($actor === null) {
				$open = [...$open, ...$adds];

				continue;
			}

			$on = $class->is($actor->getName()) ? $class : $actor;
			$owner = $this->ownerOf($fact, $actor);
			if ($owner !== null && !$this->isA($owner, $class->getName()) && !$class->is($owner)) {
				continue;
			}

			if ($fact->getMutatedComponent() !== $name) {
				$open[] = [];

				continue;
			}

			$native = $on->getNativeReflection();
			if (
				!$native->hasMethod($methodName)
				|| ($on === $class && strtolower($methodName) === strtolower('createComponent' . $name))
			) {
				continue;
			}

			$method = $native->getMethod($methodName);
			$methodKey = $on->getName() . '::' . strtolower($method->getName());
			if (isset($sites[$methodKey])) {
				continue;
			}

			$outside = [];
			if (!$method->isAbstract() && !$method->isStatic()) {
				$outside = array_values($handed[$mutating . '::' . strtolower($methodName)] ?? []);
				if ($this->writesChildOf($method, $name)) {
					$outside[] = [];
				}
			}

			$sites[$methodKey] = [$on, $method, $adds, $outside];
		}

		if ($this->isWithoutOutside()) {
			foreach ($sites as [, , $adds]) {
				$open = [...$open, ...($adds === [] ? [[]] : $adds)];
			}

			$shape = self::openedAt($shape, $open);

			return [$this->withDeclaredOutside($class, [$name], $shape), $files];
		}

		foreach ($this->outsideAddsOf($sites, $class, $name) as $methodKey => $added) {
			[, , $adds, $outside] = $sites[$methodKey];
			$open = [...$open, ...$outside];
			if ($added === null) {
				$open = [...$open, ...$adds];

				continue;
			}

			$recorder->replay($added['recorded']);
			$files = array_merge($files, $added['files']);
			if (!$added['traced']) {
				continue;
			}

			foreach ($adds as $below) {
				if (
					$added['holders'] === []
					|| in_array(RegistrationFact::STEP_CHILD, $below, true)
					|| in_array(RegistrationFact::STEP_ANY, $below, true)
					|| in_array(RegistrationFact::STEP_JOINED, $below, true)
					|| self::isBeyondRow($shape, $below)
				) {
					$open[] = $below;
				}
			}

			foreach ($added['holders'] as [$holderClass, $later, $escaped, $read, $extended, $standIn]) {
				if ($holderClass === null) {
					$open = $escaped ? [...$open, ...$adds] : $open;

					continue;
				}

				if (!$this->isA($holderClass, $class->getName())) {
					if (!$extended || !$class->is($holderClass)) {
						continue;
					}

					$escaped = $escaped && $standIn === null;
					$later = $standIn ?? $later;
				}

				$open = $escaped ? [...$open, ...$adds] : $open;
				if ($later !== null) {
					if ($outside !== []) {
						$handedLaters = $handedLaters === null ? $later : $handedLaters->joinBranch($later);
					} else {
						$laters = $laters === null ? $later : $laters->joinBranch($later);
					}

					$files = array_merge($files, $read);
				}
			}
		}

		$shape = $laters === null ? $shape : $shape->withLaterAdds($laters);
		$shape = $handedLaters === null ? $shape : $shape->withLaterAdds($handedLaters, true);

		$shape = self::openedAt($shape, $open);

		return [$this->withDeclaredOutside($class, [$name], $shape), $files];
	}

	/**
	 * Whether the methods the site reaches the component through are the ones the class has.
	 */
	private function hasGetters(ClassReflection $class, RegistrationFact $fact): bool
	{
		if ($fact->getGetters() === []) {
			return true;
		}

		if (!$this->reflectionProvider->hasClass($fact->getMutatingClass())) {
			return false;
		}

		$on = $this->reflectionProvider->getClass($fact->getMutatingClass());
		$on = $class->is($on->getName()) ? $class : $on;
		foreach ($fact->getGetters() as $getter) {
			[$declaring, $method] = explode('::', $getter);
			if (
				!$on->hasNativeMethod($method)
				|| $on->getNativeMethod($method)->getDeclaringClass()->getName() !== $declaring
			) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The shape open where a site adds, at each path from the form.
	 *
	 * @param list<list<string>> $paths
	 */
	private static function openedAt(FormShape $shape, array $paths): FormShape
	{
		foreach ($paths as $path) {
			$shape = self::openedAlong($shape, $path);
		}

		return $shape;
	}

	/**
	 * @param list<string> $path a path the shape does not hold opens nothing
	 */
	private static function openedAlong(FormShape $shape, array $path): FormShape
	{
		$step = $path[0] ?? null;
		$below = array_slice($path, 1);
		if ($step === RegistrationFact::STEP_JOINED) {
			return self::openedAlong($shape, $below);
		}

		$isAny = $step === RegistrationFact::STEP_ANY || $step === RegistrationFact::STEP_RETURNED;
		if ($step === null || $isAny) {
			$shape = $shape->withUnknownReason(UnknownReason::EXTERNAL_MUTATION_UNMODELLED);
		}

		if ($step === null) {
			return $shape;
		}

		$rest = $isAny ? [RegistrationFact::STEP_ANY] : $below;
		$opens = static fn (string $name): bool => $isAny || $step === RegistrationFact::STEP_CHILD || $step === $name;
		$containers = $shape->getContainers();
		foreach ($containers as $name => $container) {
			if ($opens((string) $name)) {
				$containers[$name] = self::openedAlong($container, $rest);
			}
		}

		$replicators = $shape->getReplicators();
		foreach ($replicators as $name => $replicator) {
			if ($opens((string) $name)) {
				// The first name below a replicator is the one of a row.
				$isRowNamed = !in_array(
					$rest[0] ?? null,
					[RegistrationFact::STEP_ANY, RegistrationFact::STEP_RETURNED, RegistrationFact::STEP_JOINED],
					true,
				);
				$replicators[$name] = new ReplicatorShape(
					$rest === [] ? $replicator->getInner() : self::openedAlong(
						$replicator->getInner(),
						$isRowNamed ? array_slice($rest, 1) : $rest,
					),
					self::openedAlong($replicator->getOwn(), $rest),
				);
			}
		}

		return $shape->withComponents($shape->getSlots(), $containers, $replicators);
	}

	/**
	 * Whether the path leads past a row of a replicator, or to a row by no name: a trace of another method than the one
	 * giving the row factory does not know what the rows hold.
	 *
	 * @param list<string> $path
	 */
	private static function isBeyondRow(FormShape $shape, array $path): bool
	{
		foreach ($path as $depth => $step) {
			if (isset($shape->getReplicators()[$step])) {
				$rest = array_slice($path, $depth + 1);

				return count($rest) > 1 || $rest === [RegistrationFact::STEP_RETURNED];
			}

			$shape = $shape->getContainers()[$step] ?? null;
			if ($shape === null) {
				return false;
			}
		}

		return false;
	}

	/**
	 * What each method adds to components of that name, first of the methods no other process is tracing; null for a
	 * method no trace runs.
	 *
	 * @param array<string, array{ClassReflection, ReflectionMethod, list<list<string>>, list<list<string>>}> $sites
	 * @return array<string, OutsideAdds|null>
	 */
	private function outsideAddsOf(array $sites, ClassReflection $class, string $name): array
	{
		$added = [];
		foreach ([false, true] as $wait) {
			foreach ($sites as $methodKey => [$on, $method]) {
				if ($method->isAbstract() || $method->isStatic()) {
					$added[$methodKey] = null;
				} else {
					$added[$methodKey] ??= $this->outsideAdds($on, $method, $name, $on === $class, $wait);
				}
			}
		}

		$ordered = [];
		foreach ($sites as $methodKey => $_) {
			$ordered[$methodKey] = $added[$methodKey];
		}

		return $ordered;
	}

	/**
	 * What the method, run on its own, adds to the components of that name whoever holds them; kept in the shape store,
	 * the same for every form asking.
	 *
	 * @param bool $built whether the method runs on the instance holding the component, built before it
	 * @return OutsideAdds|null
	 *   null where another process traces it and $wait is false
	 */
	private function outsideAdds(
		ClassReflection $on,
		ReflectionMethod $method,
		string $name,
		bool $built,
		bool $wait
	): ?array
	{
		$key = $on->getName() . '::' . strtolower($method->getName()) . "\0" . $name . ($built ? "\0built" : '');
		if (isset($this->outside[$key])) {
			return $this->outside[$key];
		}

		$storeKey = self::FORMAT_VERSION . "\0outside\0" . $key;
		$added = $this->keptOutsideAdds($key, $storeKey);
		if ($added !== null) {
			return $added;
		}

		$claim = $this->cache->claim($storeKey, FormShapeCache::CLAIM_OUTSIDE_ADDS, $wait);
		if ($claim === false) {
			return null;
		}

		try {
			$added = $claim === null ? null : $this->keptOutsideAdds($key, $storeKey);
			if ($added !== null) {
				return $added;
			}

			// No question open here is asked beneath the trace, so its value is the one a trace asked for alone has.
			[$added, $context] = $this->questions->detached(
				fn (): array => $this->questions->settling(function () use ($on, $method, $name, $built): array {
					$traced = $this->tracedOutsideAdds($on, $method, $name, $built);

					return [$traced, $traced[1]];
				}),
			);
			[, $validation] = $this->kept(null, $added['files'], [], $added['recorded']);
			if ($context) {
				$this->cache->markUnkept($storeKey, $validation);

				return $added;
			}

			$this->cache->storeValidated($storeKey, $added, $validation);

			return $this->outside[$key] = $added;
		} finally {
			if ($claim !== null) {
				$this->cache->release($claim);
			}
		}
	}

	/**
	 * @return OutsideAdds|null
	 */
	private function keptOutsideAdds(string $key, string $storeKey): ?array
	{
		/** @var array{traced: bool, holders: list<OutsideHolder>, files: list<string>, recorded: array<string, string>}|null $kept */
		$kept = $this->cache->readValidated($storeKey);
		if ($kept !== null) {
			$this->outside[$key] = $kept;
		}

		return $kept;
	}

	/**
	 * @return array{OutsideAdds, bool}
	 *   whether the value depends on the questions open here
	 */
	private function tracedOutsideAdds(ClassReflection $on, ReflectionMethod $method, string $name, bool $built): array
	{
		$this->questions->computing('forms outside adds');
		[[$holders, $files], $recorded] = $this->beneathOutside(
			fn (): array => $this->cache->recorder()->capture(
				fn (): array => $this->outsideHolders($on, $method, $name, $built),
			),
		);

		return [
			['traced' => $holders !== null, 'holders' => $holders ?? [], 'files' => $files, 'recorded' => $recorded],
			!$this->questions->lastStorable(),
		];
	}

	/**
	 * @return array{list<OutsideHolder>|null, list<string>}
	 */
	private function outsideHolders(ClassReflection $on, ReflectionMethod $method, string $name, bool $built): array
	{
		$trace = $this->traceMethod($on, $method, true, $built ? $name : null);
		if ($trace === null) {
			return [null, []];
		}

		$pending = $this->takeRowFiles();
		[$state, $hooks, $files] = $trace;
		$tree = $state->getComponentTree();
		$holders = [];
		foreach ($tree->parents() as $parent) {
			$held = $tree->held($parent, $name);
			if ($held === []) {
				continue;
			}

			$holderClass = $parent === ValueId::ENTRY
				? $on->getName()
				: (ValueId::isAllocation($parent) ? ValueId::allocatedClass($parent) : null);
			$forms = [];
			$standIns = [];
			$escaped = false;
			foreach ($held as $id => $_) {
				if ($hooks->getAdds()->isStandIn($id)) {
					$standIns[$id] = true;
				} elseif (ValueId::isAllocation($id) && $this->isA(ValueId::allocatedClass($id), Container::class)) {
					$forms[$id] = true;
				} else {
					$escaped = true;
				}
			}

			$escaped = $escaped || $forms === [];
			$later = $holderClass === null || $forms === []
				? null
				: $this->projection($hooks)->project($state, $forms, $on->getName());
			$standIn = $holderClass === null || $standIns === []
				? null
				: $this->projection($hooks)->project($state, $standIns, $on->getName());
			$holders[] = [
				$holderClass,
				$later === null ? null : TypeCanonicalizer::canonicalizeShape($later),
				$escaped,
				$later === null && $standIn === null ? [] : $this->takeRowFiles(),
				$hooks->getAdds()->mayBeOfSubclass($parent),
				$standIn === null ? null : TypeCanonicalizer::canonicalizeShape($standIn),
			];
		}

		$this->rowFiles = $pending;
		foreach ($hooks->getAdds()->unfollowed() as $child) {
			$path = ComponentTree::childOf($child);
			if ($path !== null && $path[1] === $name) {
				$holders[] = [
					$this->unfollowedClass($on, $path[0]),
					null,
					true,
					[],
					!ValueId::isAllocation($path[0]) || $hooks->getAdds()->mayBeOfSubclass($path[0]),
					null,
				];
			}
		}

		return [$holders, $files];
	}

	/**
	 * The class the container the tree does not follow is of or extends, as its factory declares it.
	 */
	private function unfollowedClass(ClassReflection $on, string $container): ?string
	{
		if (ValueId::isAllocation($container)) {
			return ValueId::allocatedClass($container);
		}

		$path = ComponentTree::childOf($container);

		return $path === null || $path[0] !== ValueId::ENTRY || $path[1] === null
			? null
			: $this->declaredComponentClass($on->getName(), $path[1], []);
	}

	/**
	 * Whether the method writes a child of the component by an offset (`$this['form']['x'] = new TextInput()`), which the
	 * trace leaves to the instance judgement.
	 */
	private function writesChildOf(ReflectionMethod $method, string $name): bool
	{
		$file = $method->getFileName();
		$line = $method->getStartLine();
		$node = $file === false || $line === false
			? null
			: $this->summaries->methodNode(
				$file,
				$line,
				$method->getName(),
				$method->getDeclaringClass()->getName(),
			);
		if ($node === null) {
			return false;
		}

		return (new NodeFinder())->findFirst($node->stmts ?? [], static function (Node $inner) use ($name): bool {
			if (!$inner instanceof Assign || !$inner->var instanceof ArrayDimFetch) {
				return false;
			}

			$receiver = $inner->var->var;

			return ($receiver instanceof ArrayDimFetch && ComponentPath::offsetName($receiver->dim) === $name)
				|| ($receiver instanceof MethodCall && $receiver->name instanceof Identifier
					&& $receiver->name->toLowerString() === 'getcomponent'
					&& !$receiver->isPartialFunctionApplication()
					&& ($receiver->getArgs()[0]->value ?? null) instanceof String_
					&& $receiver->getArgs()[0]->value->value === $name);
		}) !== null;
	}

	/**
	 * The class owning the mutated component as the syntax names it: the mutating class, the class its factory of the
	 * owning component declares it returns, null where neither tells.
	 */
	private function ownerOf(RegistrationFact $fact, ClassReflection $mutating): ?string
	{
		if ($fact->getOwnerScope() === RegistrationFact::OWNER_SELF) {
			return $mutating->getName();
		}

		$factory = 'createComponent' . ucfirst($fact->getOwnerComponent());
		if ($fact->getOwnerScope() !== RegistrationFact::OWNER_COMPONENT || !$mutating->hasNativeMethod($factory)) {
			return null;
		}

		$classes = $mutating->getNativeMethod($factory)->getVariants()[0]->getReturnType()->getObjectClassNames();

		return count($classes) === 1 && $this->isA($classes[0], IComponent::class) ? $classes[0] : null;
	}

	/**
	 * @param list<PathState> $states
	 */
	private static function joined(array $states): ?FormsTraceState
	{
		$joined = null;
		foreach ($states as $state) {
			$domain = $state->getDomain();
			if ($domain instanceof FormsTraceState) {
				$next = $joined === null ? $domain : $joined->joinedWith($domain, '');
				$joined = $next instanceof FormsTraceState ? $next : null;
			}
		}

		return $joined;
	}

	/**
	 * @return array{FormShape|null, list<string>, list<string>}
	 */
	private function compute(string $ownerClass, string $path): array
	{
		if (!$this->reflectionProvider->hasClass($ownerClass)) {
			return [null, [], [$ownerClass]];
		}

		$class = $this->reflectionProvider->getClass($ownerClass);
		$files = self::ancestry($class);
		$segments = $path === '' ? [] : ComponentPath::split($path);
		foreach ($segments as $segment) {
			if (!ComponentPath::isValidSegment($segment)) {
				return [null, [], []];
			}
		}

		if (!$class->is(IContainer::class)) {
			return count($segments) === 1 && !$class->isAbstract()
				? $this->computeDirect($class, 'createComponent' . ucfirst($segments[0]), $segments[0], $files)
				: [null, $files, []];
		}

		if ($class->isAbstract()) {
			return $this->computeAbstract($class, $path, $segments, $files);
		}

		return $this->joinedWithSubclasses(
			$class,
			$this->computeTraced($class, $segments, $files),
			$segments === [] ? [] : ['createcomponent' . strtolower($segments[0]), 'createcomponent', '__construct'],
			fn (string $subclass): array => $this->compute($subclass, $path),
		);
	}

	/**
	 * @return array{FormShape|null, list<string>, list<string>}
	 */
	private function computeExact(string $ownerClass, string $name): array
	{
		if (!$this->reflectionProvider->hasClass($ownerClass)) {
			return [null, [], [$ownerClass]]; // @codeCoverageIgnore asked of the class of a reflection found
		}

		$class = $this->reflectionProvider->getClass($ownerClass);

		return $this->computeTraced($class, [$name], self::ancestry($class), true);
	}

	/**
	 * None where a scanned subclass may give another component.
	 *
	 * @return array{FormShape|null, list<string>, list<string>}
	 */
	private function computeControl(string $ownerClass, string $name): array
	{
		if (!$this->reflectionProvider->hasClass($ownerClass)) {
			return [null, [], [$ownerClass]]; // @codeCoverageIgnore asked of the class of a reflection found
		}

		$class = $this->reflectionProvider->getClass($ownerClass);
		$files = self::ancestry($class);
		if (!$class->is(IContainer::class) || $class->isAbstract() || !ComponentPath::isValidSegment($name)) {
			return [null, $files, []];
		}

		$this->recordSubclasses($class);
		$changing = $this->subclasses->changingSubclassesOf(
			$class,
			['createcomponent' . strtolower($name), 'createcomponent', '__construct'],
		);
		if ($changing !== null && $changing !== [[], false]) {
			return [null, $files, []];
		}

		[$shape, $read, $absent] = $this->computeTraced($class, [$name], $files, false, BaseControl::class);
		$given = $shape === null ? null : $shape->getClassName();

		return [$given !== null && $this->isA($given, BaseControl::class) ? $shape : null, $read, $absent];
	}

	/**
	 * A class's answer joined with those of its concrete scanned subclasses declaring one of the methods: as they are in
	 * a closed project, strictly (taking away, adding nothing) in an open one; a vendor class's subclasses are not joined.
	 *
	 * @param array{FormShape|null, list<string>, list<string>} $own
	 * @param list<string> $methods
	 * @param callable(string): array{FormShape|null, list<string>, list<string>} $of
	 * @return array{FormShape|null, list<string>, list<string>}
	 */
	private function joinedWithSubclasses(ClassReflection $class, array $own, array $methods, callable $of): array
	{
		[$shape, $read, $absent] = $own;
		$file = $class->getFileName();
		if (
			$shape === null
			|| $methods === []
			|| $class->isFinalByKeyword()
			|| $file === null
			|| !$this->boundary->isFirstParty($file)
		) {
			return $own;
		}

		$this->recordSubclasses($class);
		$changing = $this->subclasses->changingSubclassesOf($class, $methods);
		if ($changing === null) {
			return $own;
		}

		$strict = !$this->subclasses->isClosedProject();
		$unread = FormShape::empty($shape->getClassName())->withUnknownReason(UnknownReason::UNFOLLOWED_CALL);
		foreach ($changing[0] as $subclass) {
			[$one, $oneRead, $oneAbsent] = $of($subclass);
			$read = array_merge($read, $oneRead);
			$absent = array_merge($absent, $oneAbsent);
			$one ??= $unread;
			$shape = $shape->joinBranch($strict ? $one->restrictedTo($shape) : $one);
		}

		if ($changing[1]) {
			$shape = $shape->joinBranch($strict ? $unread->restrictedTo($shape) : $unread);
		}

		return [$shape, $read, $absent];
	}

	private function isAbstract(string $class): bool
	{
		return $this->reflectionProvider->hasClass($class) && $this->reflectionProvider->getClass($class)->isAbstract();
	}

	private function recordSubclasses(ClassReflection $class): void
	{
		$dependency = $this->subclasses->dependency($class);
		if ($dependency !== null) {
			$this->cache->recorder()->recordValue($dependency[0], $dependency[1]);
		}
	}

	/**
	 * @param list<string> $segments
	 * @param list<string> $files
	 * @param class-string $kind of a component that is no form answered by its class
	 * @return array{FormShape|null, list<string>, list<string>}
	 */
	private function computeTraced(
		ClassReflection $class,
		array $segments,
		array $files,
		bool $exact = false,
		string $kind = IContainer::class
	): array
	{
		$trace = $this->trace($class, $segments, null, $exact);
		if ($trace === null) {
			return [null, $files, []];
		}

		[$state, $hooks, $read] = $trace;
		$tree = $state->getComponentTree();
		$ids = [ValueId::ENTRY => true];
		$holderClass = $class->getName();
		$parentClass = null;
		$parents = $ids;
		foreach ($segments as $position => $segment) {
			$parentClass = $holderClass;
			$parents = $ids;
			$next = [];
			foreach ($ids as $id => $_) {
				$next += $tree->held($id, $segment);
			}

			$ids = $next;
			$holder = $position < count($segments) - 1
				? $this->componentClassOf($ids) ?? $this->declaredComponentClass($holderClass, $segment, $ids)
				: null;
			// What a multiplier gives is known where it was created, not by its class.
			if ($holder !== null && $holder !== Multiplier::class) {
				[$shape, $holderRead, $absent] = $this->compute(
					$holder,
					implode('-', array_slice($segments, $position + 1)),
				);

				return [$shape, array_merge($read, $holderRead), $absent];
			}

			$first = array_key_first($ids);
			$holderClass = count($ids) === 1 && $first !== null && ValueId::isAllocation($first)
				? ValueId::allocatedClass($first)
				: null;
		}

		$forms = [];
		$unknown = false;
		foreach ($ids as $id => $_) {
			if ($id === ValueId::ENTRY ? $class->is(Container::class) : (
				ValueId::isAllocation($id) && $this->isA(ValueId::allocatedClass($id), Container::class)
			)) {
				$forms[$id] = true;
			} elseif (!ValueId::isAllocation($id)) {
				$unknown = true;
			}
		}

		if ($forms === []) {
			$holder = $segments === [] || !self::certainlyHeld($tree, $parents, $segments[count($segments) - 1])
				? null
				: $this->componentClassOf($ids, $kind) ?? $this->declaredComponentClass(
					$parentClass,
					$segments[count($segments) - 1],
					$ids,
					$kind,
				);
			if ($holder !== null) {
				return [FormShape::empty($holder)->withUnknownReason(UnknownReason::UNFOLLOWED_CALL), $read, []];
			}

			return [
				$unknown && count($segments) === 1
					? $this->unresolvedForm($class, 'createComponent' . ucfirst($segments[0]))
					: null,
				$read,
				[],
			];
		}

		$shape = $this->projection($hooks)->project($state, $forms, $class->getName());
		$read = array_merge($read, $this->takeRowFiles());
		$shape = $segments === [] ? $this->withDeclaredOutside($class, [], $shape) : $shape;
		$holding = count($segments) === 1
			? $class
			: ($parentClass === Multiplier::class ? $this->reflectionProvider->getClass(Multiplier::class) : null);
		if ($holding !== null) {
			[$shape, $outside] = $this->withOutsideAdds($holding, $segments[count($segments) - 1], $shape);
			$read = array_merge($read, $outside);
			if (
				$holding !== $class
				&& in_array(UnknownReason::EXTERNAL_MUTATION_UNMODELLED, $shape->getUnknown()->getReasons(), true)
			) {
				// An add to a child read by a computed name has no type the adds of the project are matched by.
				$shape = $shape->withUnknownReason(UnknownReason::UNFOLLOWED_CALL);
			}
		}

		return [
			$unknown
				? $shape->joinBranch(
					FormShape::empty($shape->getClassName())->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN),
				)
				: $shape,
			$read,
			[],
		];
	}

	/**
	 * A component that is no form is answered only where every path holds it: its class says nothing of a maybe.
	 *
	 * @param array<string, true> $parents
	 */
	private static function certainlyHeld(ComponentTreeState $tree, array $parents, string $name): bool
	{
		foreach ($parents as $parent => $_) {
			if ($tree->presence($parent, $name) !== Certainty::HAPPENS) {
				return false;
			}
		}

		return $parents !== [];
	}

	/**
	 * The one class of the components a path reaches that are no form (a control the owner creates, by `new` or by an
	 * interface factory): what is below them is that class's answer.
	 *
	 * @param array<string, true> $ids
	 * @param class-string $kind
	 */
	private function componentClassOf(array $ids, string $kind = IContainer::class): ?string
	{
		$class = null;
		foreach ($ids as $id => $_) {
			$one = ValueId::isAllocation($id) ? ValueId::allocatedClass($id) : null;
			if (
				$one === null
				|| ($class !== null && $class !== $one)
				|| !$this->isA($one, $kind)
				|| $this->isA($one, Container::class)
			) {
				return null;
			}

			$class = $one;
		}

		return $class;
	}

	/**
	 * A component of unknown origin (a property never assigned in code the trace reads) is of the one component class
	 * that is no form its factory declares.
	 *
	 * @param array<string, true> $ids
	 * @param class-string $kind
	 */
	private function declaredComponentClass(
		?string $holderClass,
		string $segment,
		array $ids,
		string $kind = IContainer::class
	): ?string
	{
		foreach ($ids as $id => $_) {
			if (ValueId::isAllocation($id)) {
				return null;
			}
		}

		$factory = 'createComponent' . ucfirst($segment);
		if (
			$holderClass === null
			|| !$this->reflectionProvider->hasClass($holderClass)
			|| !$this->reflectionProvider->getClass($holderClass)->hasNativeMethod($factory)
		) {
			return null; // @codeCoverageIgnore nondeterministic: depends on how PHPStan splits the files between workers
		}

		$classes = TypeCombinator::removeNull(
			$this->reflectionProvider->getClass($holderClass)->getNativeMethod(
				$factory,
			)->getVariants()[0]->getReturnType(),
		)->getObjectClassReflections();

		return count($classes) === 1 && $classes[0]->is($kind) && !$classes[0]->is(Container::class)
			? $classes[0]->getName()
			: null;
	}

	/**
	 * A class that is no container holds no component: its factory of the name is a method code calls directly
	 * (`$form = $this->createComponentForm()`), whose answer is what it returns.
	 *
	 * @param list<string> $files
	 * @return array{FormShape|null, list<string>, list<string>}
	 */
	private function computeDirect(ClassReflection $class, string $factory, string $name, array $files): array
	{
		$native = $class->getNativeReflection();
		if (!$native->hasMethod($factory)) {
			return [null, $files, []];
		}

		$method = $native->getMethod($factory);
		$file = $method->getFileName();
		if ($method->isStatic() || $file === false || !$this->boundary->isFirstParty($file)) {
			return [null, $files, []];
		}

		$trace = $this->trace($class, [$name], $method->getName());
		if ($trace === null) {
			return [null, $files, []];
		}

		[$state, $hooks, $read, $returned] = $trace;
		$forms = [];
		$unknown = false;
		$others = [];
		foreach ($returned as $id => $_) {
			if (ValueId::isAllocation($id) && $this->isA(ValueId::allocatedClass($id), Container::class)) {
				$forms[$id] = true;
			} else {
				$unknown = true;
				$others[ValueId::isAllocation($id) ? ValueId::allocatedClass($id) : ''] = true;
			}
		}

		// A component that is no form the factory creates on every path is of its class, open for what the trace does not
		// enumerate of it.
		if ($forms === [] && count($others) === 1 && !isset($others[''])) {
			return [
				FormShape::empty(array_key_first($others))->withUnknownReason(UnknownReason::UNFOLLOWED_CALL),
				$read,
				[],
			];
		}

		if ($forms === []) {
			return [$unknown ? $this->unresolvedForm($class, $factory) : null, $read, []];
		}

		$shape = $this->projection($hooks)->project($state, $forms, $class->getName());

		return [
			$unknown
				? $shape->joinBranch(
					FormShape::empty($shape->getClassName())->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN),
				)
				: $shape,
			array_merge($read, $this->takeRowFiles()),
			[],
		];
	}

	/**
	 * A factory returning a value whose origin the trace cannot establish gives the form it declares, open: never a
	 * closed shape lacking what the unread code adds, never no answer. An abstract factory is its subclasses' answer.
	 */
	private function unresolvedForm(ClassReflection $class, string $factory): ?FormShape
	{
		if (!$class->hasNativeMethod($factory) || $class->getNativeReflection()->getMethod($factory)->isAbstract()) {
			return null;
		}

		$classes = TypeCombinator::removeNull(
			$class->getNativeMethod($factory)->getVariants()[0]->getReturnType(),
		)->getObjectClassReflections();

		return count($classes) === 1 && $classes[0]->is(Container::class)
			? FormShape::empty($classes[0]->getName())->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN)
			: null;
	}

	/**
	 * A first-party method of a class building and returning a form (`$form = $this->formFactory->create()`) answers
	 * what it returns, run on a new instance of the class as the direct call of a factory.
	 *
	 * @return array{FormShape|null, list<string>, list<string>}
	 */
	private function computeFactoryMethod(string $className, string $methodName): array
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return [null, [], [$className]];
		}

		$class = $this->reflectionProvider->getClass($className);
		$files = self::ancestry($class);
		if ($class->isAbstract() || $class->isInterface()) {
			return [null, $files, []];
		}

		return $this->joinedWithSubclasses(
			$class,
			$this->computeDirect($class, $methodName, "\0method\0" . $methodName, $files),
			[strtolower($methodName), '__construct'],
			fn (string $subclass): array => $this->computeFactoryMethod($subclass, $methodName),
		);
	}

	/**
	 * A property holds what each method binding it with a plain assignment leaves in it, then each other method
	 * mentioning it as an arm; open for PROPERTY_WRITE_UNMODELLED where it may be written another way.
	 *
	 * @return array{0: FormShape|null, 1: list<string>, 2: list<string>, 3?: list<string>, 4?: list<FormShape>}
	 */
	private function computeProperty(string $className, string $propertyName): array
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return [null, [], [$className]];
		}

		$class = $this->reflectionProvider->getClass($className);
		$files = self::ancestry($class);
		if (!$class->hasNativeProperty($propertyName)) {
			return $this->subclassProperty($class, $propertyName, $files);
		}

		if ($class->getNativeProperty($propertyName)->isStatic()) {
			return [null, $files, []];
		}

		$declared = $class->getNativeReflection()->getProperty($propertyName);
		$open = $declared->isPublic() || ($declared->isProtected() && $this->subclassMayAccess($class, $propertyName));
		$binders = [];
		$readers = [];
		foreach ($class->getNativeReflection()->getMethods() as $method) {
			$file = $method->getFileName();
			$line = $method->getStartLine();
			$node = $method->isStatic() || $file === false || $line === false || !$this->boundary->isFirstParty($file)
				? null
				: $this->summaries->methodNode(
					$file,
					$line,
					$method->getName(),
					$method->getDeclaringClass()->getName(),
				);
			if ($node !== null && self::readsOnOther($node, $propertyName)) {
				$open = true;
			}

			if ($node === null || !PropertyFormAccess::mentionsProperty($node, $propertyName)) {
				continue;
			}

			$files[] = $file;
			$open = $open || PropertyFormAccess::hasUnattributableAccess($node, $propertyName);
			if (PropertyFormAccess::bindsProperty($node, $propertyName)) {
				$binders[] = $method;
			} else {
				$readers[] = $method;
			}
		}

		if ($binders === []) {
			return [null, $files, []];
		}

		$hooks = $this->hooks();
		$hooks->keepProperty($propertyName);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			$class,
		);
		$states = [];
		foreach ($binders as $binder) {
			$flow = $composer->invoke(
				$binder,
				[new PathState([], new FormsTraceState(ComponentTreeState::empty()->withParent(ValueId::ENTRY)))],
			);
			$bound = array_merge($flow->states(Flow::NEXT), $flow->states(Flow::RETURN));
			$states = array_merge($states, $bound);
			foreach ($bound === [] ? [] : $readers as $reader) {
				$flow = $composer->invoke($reader, $bound);
				$states = array_merge($states, $flow->states(Flow::NEXT), $flow->states(Flow::RETURN));
			}
		}

		$joined = null;
		$forms = [];
		$unknown = false;
		$sendersRead = [];
		foreach ($this->fired($composer, $hooks, $class, $states, $sendersRead) as $state) {
			$held = $state->field(ValueId::ENTRY, $propertyName);
			$domain = $state->getDomain();
			if ($held === [] || !$domain instanceof FormsTraceState) {
				continue;
			}

			foreach ($held as $id => $_) {
				if (ValueId::isAllocation($id) && $this->isA(ValueId::allocatedClass($id), Container::class)) {
					$forms[$id] = true;
				} else {
					$unknown = true;
				}
			}

			$next = $joined === null ? $domain : $joined->joinedWith($domain, '');
			$joined = $next instanceof FormsTraceState ? $next : null;
		}

		$files = [...$files, ...$composer->getReadFiles(), ...$hooks->getReadFiles(), ...$sendersRead];
		if ($joined === null || $forms === []) {
			return [null, $files, []];
		}

		$projection = $this->projection($hooks);
		$shapes = [$projection->project($joined, $forms, $class->getName())];
		foreach (count($forms) > 1 || $unknown ? $forms : [] as $id => $_) {
			$shapes[] = $projection->project($joined, [$id => true], $class->getName());
		}

		if ($unknown) {
			$other = FormShape::empty($shapes[0]->getClassName())->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN);
			$shapes[0] = $shapes[0]->joinBranch($other);
			$shapes[] = $other;
		}

		if ($open) {
			$shapes = array_map(
				static fn (FormShape $shape): FormShape => $shape->withUnknownReason(
					UnknownReason::PROPERTY_WRITE_UNMODELLED,
				),
				$shapes,
			);
		}

		return [$shapes[0], array_merge($files, $this->takeRowFiles()), [], [], array_slice($shapes, 1)];
	}

	/**
	 * A property the class reads but its subclasses declare: in a closed project the join of the concrete scanned
	 * subclasses, in an open one strictly what the class defines; no answer where `__get()` may answer the read.
	 *
	 * @param list<string> $files
	 * @return array{0: FormShape|null, 1: list<string>, 2: list<string>, 3?: list<string>, 4?: list<FormShape>}
	 */
	private function subclassProperty(ClassReflection $class, string $property, array $files): array
	{
		$file = $class->getFileName();
		if (
			$class->isFinalByKeyword()
			|| $file === null
			|| !$this->boundary->isFirstParty($file)
			|| $this->readsMagically($class, $property)
		) {
			return [null, $files, []];
		}

		$typed = $class->hasInstanceProperty($property)
			? $class->getInstanceProperty($property, new OutOfClassScope())->getReadableType()->getObjectClassNames()
			: [];
		$typedClass = count($typed) === 1 && $this->isA($typed[0], Container::class) ? $typed[0] : null;
		if (!$this->subclasses->isClosedProject()) {
			if ($class->isAbstract()) {
				return [FormShape::empty($typedClass)->withUnknownReason(UnknownReason::SUBCLASS), $files, []];
			}

			$changed = false;
			foreach ($class->getNativeReflection()->getMethods() as $method) {
				$methodFile = $method->getFileName();
				$line = $method->getStartLine();
				$node = $method->isStatic() || $methodFile === false || $line === false
					|| !$this->boundary->isFirstParty($methodFile)
					? null
					: $this->summaries->methodNode(
						$methodFile,
						$line,
						$method->getName(),
						$method->getDeclaringClass()->getName(),
					);
				$changed = $changed || ($node !== null && !PropertyFormAccess::onlyReadsProperty($node, $property));
			}

			$shape = FormShape::empty($typedClass);

			return [$changed ? $shape->withUnknownReason(
				UnknownReason::PROPERTY_WRITE_UNMODELLED,
			) : $shape, $files, []];
		}

		$this->recordSubclasses($class);
		$subclasses = $this->subclasses->concreteSubclassesOf($class);
		if ($subclasses === null) {
			return [null, $files, []];
		}

		[$names, $unknown] = $subclasses;
		$none = !$class->isAbstract();
		$shape = null;
		$forms = [];
		$absent = [];
		foreach ($names as $name) {
			if (!$this->reflectionProvider->hasClass($name)) {
				$unknown = true;

				continue;
			}

			$subclass = $this->reflectionProvider->getClass($name);
			$files = array_merge($files, self::ancestry($subclass));
			if (
				!$subclass->hasNativeProperty($property)
				|| $subclass->getNativeReflection()->getProperty($property)->isPrivate()
			) {
				if ($this->readsMagically($subclass, $property)) {
					$unknown = true;
				} else {
					$none = true;
				}

				continue;
			}

			$computed = $this->computeProperty($name, $property);
			[$one, $oneRead, $oneAbsent] = $computed;
			$files = array_merge($files, $oneRead);
			$absent = array_merge($absent, $oneAbsent);
			if ($one === null) {
				$unknown = true;
			} else {
				$shape = $shape === null ? $one : $shape->joinBranch($one);
				$ofOne = $computed[4] ?? [];
				$forms = [...$forms, ...($ofOne === [] ? [$one] : $ofOne)];
			}
		}

		$className = $shape === null ? $typedClass : $shape->getClassName();
		foreach (
			[
				$none ? FormShape::empty($className) : null,
				$unknown ? FormShape::empty($className)->withUnknownReason(UnknownReason::UNFOLLOWED_CALL) : null,
			] as $branch
		) {
			if ($branch !== null) {
				$shape = $shape === null ? $branch : $shape->joinBranch($branch);
				$forms[] = $branch;
			}
		}

		return [$shape, $files, $absent, [], count($forms) > 1 ? $forms : []];
	}

	/**
	 * Whether reading the property the object does not declare (or declares private in a subclass) may run code: a
	 * `__get()` other than nette/utils' SmartObject's, or SmartObject's reaching a getter.
	 */
	private function readsMagically(ClassReflection $class, string $property): bool
	{
		$native = $class->getNativeReflection();
		if (!$native->hasMethod('__get')) {
			return false;
		}

		$smartObject = $this->reflectionProvider->hasClass(SmartObject::class)
			? $this->reflectionProvider->getClass(SmartObject::class)->getFileName()
			: null;
		if ($smartObject === null || $native->getMethod('__get')->getFileName() !== $smartObject) {
			return true;
		}

		foreach (['get', 'is'] as $prefix) {
			$method = $prefix . ucfirst($property);
			if ($native->hasMethod($method) && $native->getMethod($method)->isPublic()) {
				return true;
			}
		}

		return MagicProperties::getter($class, $property) !== null;
	}

	/**
	 * The property read on another object of the class (`$other->form`), which code there may change.
	 */
	private static function readsOnOther(ClassMethod $method, string $propertyName): bool
	{
		return (new NodeFinder())->findFirst(
			$method->stmts ?? [],
			static fn (Node $node): bool => ($node instanceof PropertyFetch || $node instanceof NullsafePropertyFetch)
				&& $node->name instanceof Identifier
				&& $node->name->toString() === $propertyName
				&& !($node->var instanceof Variable && $node->var->name === 'this'),
		) !== null;
	}

	/**
	 * The subclass's own answer where the store keeps it, which every process reads.
	 *
	 * @return array{FormShape|null, list<string>, list<string>}
	 */
	private function computeSubclass(string $subclass, string $path): array
	{
		$answer = $this->shapeOf($subclass, $path);
		$validation = $this->cache->validationOf(
			self::FORMAT_VERSION . "\0" . $this->stratified(self::shapeKey($this->canonical($subclass), $path)),
		);
		if ($validation === null) {
			return $this->compute($subclass, $path);
		}

		// The answer's dependencies leave out the files outside the first-party paths, which only validate it, and what a
		// peer completing a cycle stored the answer with since this process computed it.
		[$files, $others] = DependencyRecorder::split(array_diff_key($validation, $answer->getDependencies()));
		$this->cache->recorder()->replay($answer->getDependencies() + $others);

		return [$answer->getShape(), [...$answer->getReadFiles(), ...$files], []];
	}

	/**
	 * A first-party abstract class holds what one of its concrete subclasses holds (SubclassUniverse): their join in a
	 * closed project, joined with the class's own open builder otherwise, read strictly and open in an open project.
	 *
	 * @param list<string> $segments
	 * @param list<string> $files
	 * @return array{FormShape|null, list<string>, list<string>}
	 */
	private function computeAbstract(ClassReflection $class, string $path, array $segments, array $files): array
	{
		$file = $class->getFileName();
		if ($file === null || !$this->boundary->isFirstParty($file)) {
			return [null, $files, []];
		}

		$this->recordSubclasses($class);
		$subclasses = $this->subclasses->concreteSubclassesOf($class);
		$closed = $this->subclasses->isClosedProject();
		$joinsOnly = $closed && $subclasses !== null && ($subclasses[0] !== [] || $subclasses[1]);
		[$own, $read, $absent] = $this->computeTraced($class, $segments, $files);
		if ($own === null && !$closed && ($subclasses[0] ?? []) !== []) {
			return [$this->declaredForm($class, $segments), $read, $absent];
		}

		$shape = $joinsOnly ? null : $own;

		foreach ($subclasses[0] ?? [] as $subclass) {
			[$one, $oneRead, $oneAbsent] = $this->computeSubclass($subclass, $path);
			$read = array_merge($read, $oneRead);
			$absent = array_merge($absent, $oneAbsent);
			if ($one === null && $joinsOnly) {
				$one = FormShape::empty($own === null ? null : $own->getClassName())
					->withUnknownReason(UnknownReason::UNFOLLOWED_CALL);
			}

			if ($one !== null) {
				$shape = $shape === null ? $one : $shape->joinBranch($closed ? $one : $one->restrictedTo($shape));
			}
		}

		if ($shape !== null && ($subclasses[1] ?? false)) {
			$shape = $shape->joinBranch(
				FormShape::empty($shape->getClassName())->withUnknownReason(UnknownReason::UNFOLLOWED_CALL),
			);
		}

		$abstractMethods = false;
		foreach ($class->getNativeReflection()->getMethods() as $method) {
			$abstractMethods = $abstractMethods || $method->isAbstract();
		}

		if ($shape !== null && !$joinsOnly && $abstractMethods) {
			$shape = $shape->withUnknownReason(UnknownReason::UNFOLLOWED_CALL);
		}

		if ($shape !== null && !$closed) {
			$shape = $shape->withUnknownReason(UnknownReason::SUBCLASS);
		}

		return [$shape, $read, $absent];
	}

	/**
	 * An abstract factory in an open project is what it declares: a subclass the analysis does not scan may return any
	 * form of the declared class, or any component the declaration admits.
	 *
	 * @param list<string> $segments
	 */
	private function declaredForm(ClassReflection $class, array $segments): ?FormShape
	{
		$factory = count($segments) === 1 ? 'createComponent' . ucfirst($segments[0]) : null;
		if ($factory === null || !$class->hasNativeMethod($factory)) {
			return null;
		}

		$classes = TypeCombinator::removeNull(
			$class->getNativeMethod($factory)->getVariants()[0]->getReturnType(),
		)->getObjectClassReflections();

		if (count($classes) !== 1 || !$classes[0]->is(Container::class)) {
			return null;
		}

		return FormShape::empty($classes[0]->getName())
			->withUnknownReason(UnknownReason::UNFOLLOWED_CALL)
			->withUnknownReason(UnknownReason::SUBCLASS);
	}

	/**
	 * An abstract class's handler is given what it is given on each of its concrete subclasses, joined, in a closed
	 * project; in an open one the class reads only what it adds itself: no answer here.
	 *
	 * @param list<string> $files
	 * @return array{FormShape|null, list<string>, list<string>}
	 */
	private function abstractHandler(ClassReflection $class, string $method, int $index, array $files): array
	{
		$file = $class->getFileName();
		if ($file === null || !$this->boundary->isFirstParty($file) || !$this->subclasses->isClosedProject()) {
			return [null, $files, []];
		}

		$this->recordSubclasses($class);
		$shape = null;
		$read = $files;
		$absent = [];
		foreach ($this->subclasses->concreteSubclassesOf($class)[0] ?? [] as $subclass) {
			[$one, $oneRead, $oneAbsent] = $this->computeHandler($subclass, $method, $index);
			$read = array_merge($read, $oneRead);
			$absent = array_merge($absent, $oneAbsent);
			if ($one !== null) {
				$shape = $shape === null ? $one : $shape->joinBranch($one);
			}
		}

		return [$shape, $read, $absent];
	}

	/**
	 * @param list<string> $segments
	 * @return array{FormsTraceState, FormsTraceHooks, list<string>, array<string, true>}|null the last item the values the factory returned
	 */
	private function trace(
		ClassReflection $class,
		array $segments,
		?string $factory = null,
		bool $exact = false
	): ?array
	{
		$key = $class->getName() . "\0" . implode('-', $segments)
			. ($factory === null ? '' : "\0direct")
			. ($exact ? "\0exact" : '');

		return $this->remembered(
			"\0trace\0" . $key,
			fn (): ?array => $this->traceNow($class, $segments, $factory, $exact),
		);
	}

	/**
	 * @param list<string> $segments
	 * @return array{FormsTraceState, FormsTraceHooks, list<string>, array<string, true>}|null
	 */
	private function traceNow(
		ClassReflection $class,
		array $segments,
		?string $factory,
		bool $exact
	): ?array
	{
		$hooks = $this->hooks(
			null,
			0,
			$exact
				? [$class->getName(), ['createcomponent', 'createcomponent' . strtolower($segments[0] ?? '')]]
				: null,
		);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			$class,
		);
		$states = [new PathState([], new FormsTraceState(ComponentTreeState::empty()->withParent(ValueId::ENTRY)))];
		$constructor = $class->getNativeReflection()->getConstructor();
		if ($constructor !== null) {
			$flow = $composer->invoke($constructor, $states);
			$states = array_merge($flow->states(Flow::NEXT), $flow->states(Flow::RETURN));
		}

		$later = [];
		foreach ($states as $state) {
			$domain = $state->getDomain();
			if ($domain instanceof FormsTraceState) {
				$later[] = $state->withDomain($domain->withComponentTree(
					$domain->getComponentTree()->withOpened(ValueId::ENTRY, ComponentTreeState::LATER),
				));
			}
		}

		$program = [];
		$read = new Variable('this');
		if ($factory !== null) {
			$read = new MethodCall($read, new Identifier($factory));
			$program[] = new CallSite($read);
		}

		foreach ($factory === null ? $segments : [] as $segment) {
			$read = new MethodCall(
				$read,
				new Identifier('getComponent'),
				[new Arg(new String_($segment)), new Arg(new ConstFetch(new Name('false')))],
			);
			$program[] = new CallSite($read);
		}

		$frame = new Frame($class, $class, 'entry', '', 'entry', new ClassMethod('entry'));
		$joined = null;
		$sendersRead = [];
		$built = $this->fired(
			$composer,
			$hooks,
			$class,
			$composer->program($program, $frame, $later)->states(Flow::NEXT),
			$sendersRead,
		);
		$returned = [];
		foreach ($factory === null ? [] : $built as $state) {
			$returned += $state->local($frame->activation(), ValueId::result($read));
		}

		foreach ($built as $state) {
			$domain = $state->getDomain();
			if ($domain instanceof FormsTraceState) {
				$next = $joined === null ? $domain : $joined->joinedWith($domain, '');
				$joined = $next instanceof FormsTraceState ? $next : null;
			}
		}

		$files = [...$composer->getReadFiles(), ...$hooks->getReadFiles(), ...self::ancestry($class), ...$sendersRead];

		return $joined === null ? null : [$joined, $hooks, $files, $returned];
	}

	/**
	 * The paths with the events of the forms and their containers fired once more, each stored handler an arm the path
	 * may skip; a handler the trace cannot run that may add a component opens the containers holding it.
	 *
	 * @param list<PathState> $states
	 * @param list<string> $read
	 * @return list<PathState>
	 */
	private function fired(
		Composer $composer,
		FormsTraceHooks $hooks,
		ClassReflection $class,
		array $states,
		array &$read
	): array
	{
		$events = [];
		$unfired = [];
		foreach ($states as $state) {
			foreach ($state->getHeap() as $object => $fields) {
				if (!ValueId::isAllocation($object) || !$this->isFormPart(ValueId::allocatedClass($object))) {
					continue;
				}

				foreach ($fields as $field => $held) {
					if (preg_match('~^on[A-Z]~', $field) !== 1) {
						continue;
					}

					foreach ($held as $id => $_) {
						if (ValueId::isCallable($id)) {
							$events[$object][$field] = true;
						} elseif ($hooks->mayAddOnEvent($object)) {
							$unfired[$object] = true;
						}
					}
				}
			}

			$domain = $state->getDomain();
			foreach ($domain instanceof FormsTraceState ? $domain->getRecords() : [] as $object => $record) {
				foreach ($record->getHandlers() as $event => $_) {
					if (!isset($events[$object][$event]) && $hooks->mayAddOnEvent($object)) {
						$unfired[$object] = true;
					}
				}
			}
		}

		$states = $this->openedForUnfired($states, $unfired);
		if ($events === []) {
			return $states;
		}

		ksort($events);
		$frame = new Frame($class, $class, 'events', '', 'events', new ClassMethod('events'));
		$program = [];
		$locals = [];
		$objects = [];
		$forms = [];
		foreach ($events as $object => $names) {
			ksort($names);
			$local = 'fired' . count($locals);
			$locals[$local] = [$object => true];
			$objects[$local] = $object;
			foreach ($names as $event => $_) {
				if ($this->senders->givesForm(ValueId::allocatedClass($object), $event)) {
					$forms[$local] = $local . 'Form';
				}

				$program[] = new CallSite(
					new MethodCall(new Variable($local), new Identifier($event), [new Arg(new Variable($local))]),
				);
			}
		}

		$tree = new ComponentTreeModel($this->reflectionProvider);
		foreach ($states as $index => $state) {
			foreach ($locals as $local => $ids) {
				$state = $state->withLocal($frame->activation(), $local, $ids);
				if (isset($forms[$local])) {
					$state = $state->withLocal(
						$frame->activation(),
						$forms[$local],
						$tree->ancestorsOfClass($state, $ids, Form::class, $frame),
					);
				}
			}

			$states[$index] = $state;
		}

		$arguments = new FiredHandlerArguments($this->senders, $this->reflectionProvider, $frame, $objects, $forms);
		$hooks->fireIn($frame);
		$composer->handArguments($arguments);
		try {
			$fired = $composer->program($program, $frame, $states)->states(Flow::NEXT);
		} finally {
			$hooks->fireIn(null);
			$composer->handArguments(null);
		}

		$read = [...$read, ...$arguments->getReadFiles()];

		// What a handler hands to code the trace does not read opens nothing: the containers keep the openness they had
		// before the events ran, holding what the handlers add.
		$before = self::joined($states);
		foreach ($fired as $index => $state) {
			$state = $state->withoutActivation($frame->activation());
			$domain = $state->getDomain();
			if ($before !== null && $domain instanceof FormsTraceState) {
				$state = $state->withDomain($domain->withComponentTree(
					$domain->getComponentTree()->withOpennessOf($before->getComponentTree()),
				));
			}

			$fired[$index] = $state;
		}

		return $fired;
	}

	/**
	 * A handler stored where the trace does not run it that may add a component opens the containers it, or the control
	 * it is stored on, is held by (CALLBACK_TIMING).
	 *
	 * @param list<PathState> $states
	 * @param array<string, true> $unfired
	 * @return list<PathState>
	 */
	private function openedForUnfired(array $states, array $unfired): array
	{
		if ($unfired === []) {
			return $states;
		}

		foreach ($states as $index => $state) {
			$domain = $state->getDomain();
			if (!$domain instanceof FormsTraceState) {
				continue; // @codeCoverageIgnore every state of a forms trace holds a FormsTraceState
			}

			$tree = $domain->getComponentTree();
			$queue = $unfired;
			$seen = [];
			while ($queue !== []) {
				$object = array_key_first($queue);
				unset($queue[$object]);
				if (isset($seen[$object])) {
					continue;
				}

				$seen[$object] = true;
				if ($tree->tracks($object)) {
					$tree = $tree->withOpened($object, FormShapeProjection::STORED_CALLBACK);
				}

				foreach ($tree->parents() as $parent) {
					foreach ($tree->children($parent) as [$_, $held]) {
						if (isset($held[$object])) {
							$queue[$parent] = true;
						}
					}
				}
			}

			$states[$index] = $state->withDomain($domain->withComponentTree($tree));
		}

		return $states;
	}

	private function isFormPart(string $class): bool
	{
		return $this->isA($class, Container::class) || $this->isA($class, BaseControl::class);
	}

	/**
	 * The files declaring the class, its parents, interfaces and traits: whether it is a container, abstract, and which
	 * methods it has.
	 *
	 * @return list<string>
	 */
	private static function ancestry(ClassReflection $class): array
	{
		$files = [];
		foreach (
			array_merge([$class], $class->getParents(), array_values($class->getInterfaces()), array_values(
				$class->getTraits(true),
			)) as $declaring
		) {
			$file = $declaring->getFileName();
			if ($file !== null) {
				$files[] = $file;
			}
		}

		return $files;
	}

	private function isA(string $class, string $of): bool
	{
		return $this->reflectionProvider->hasClass($class) && $this->reflectionProvider->getClass($class)->is($of);
	}

	private function projection(FormsTraceHooks $hooks): FormShapeProjection
	{
		$projection = null;
		$projection = new FormShapeProjection(
			$this->reflectionProvider,
			$this->catalog,
			$this->values(),
			$this->handlerEnds ??= new HandlerEnds($this->reflectionProvider, $this->parser, $this->cache->recorder()),
			function (
				string $replicator,
				string $name,
				string $parent,
				?string $replaced,
				string $class,
				?string $stated
			) use (
				$hooks,
				&$projection
			): ?array {
				return $this->row($hooks, $replicator, $name, $parent, $projection, $replaced, $class, $stated);
			},
			$hooks->isSpent(),
			new AddConditions($hooks->getAdds()),
		);

		return $projection;
	}

	/**
	 * A replicator's row: its row factory (a closure, a callable, an invokable object) run on a new empty container of
	 * the class the code states for it (`ReplicatorRowClass`), with the traced object as its `$this`.
	 *
	 * @param string $class the replicator's class
	 * @param string|null $stated the row class the replicator states
	 * @return array{FormShape, list<ScopedSubmitter>}|null
	 */
	private function row(
		FormsTraceHooks $hooks,
		string $replicator,
		string $name,
		string $parent,
		?FormShapeProjection $projection,
		?string $replaced,
		string $class,
		?string $stated
	): ?array
	{
		$factories = $hooks->rowFactory($replicator, $parent, $name, $replaced);
		if ($factories === [] || $projection === null) {
			return null;
		}

		if ($this->reflectionProvider->hasClass($class)) {
			foreach (self::ancestry($this->reflectionProvider->getClass($class)) as $read) {
				$this->rowFiles[] = $read;
			}
		}

		$joined = null;
		foreach ($factories as [$expr, $lexical, $file, $entry, $hinted]) {
			$row = $this->oneRow(
				$expr,
				$lexical,
				$file,
				$entry,
				ReplicatorRowClass::narrowest($this->reflectionProvider, [$hinted, $stated]),
			);
			if ($row === null) {
				return null;
			}

			$joined = $joined === null ? $row : [$joined[0]->joinBranch($row[0]), [...$joined[1], ...$row[1]]];
		}

		return $joined;
	}

	/**
	 * @return array{FormShape, list<ScopedSubmitter>}|null
	 */
	private function oneRow(
		Expr $expr,
		ClassReflection $lexical,
		string $file,
		ClassReflection $entry,
		?string $stated
	): ?array
	{
		$memo = $file . ':' . $expr->getStartFilePos() . ':' . $lexical->getName() . ':' . $entry->getName() . ':'
			. $stated;
		// A row factory registering a replicator whose rows it builds itself (a comment tree, two factories building
		// each other's rows): the row asked for again while it is traced is open, for the cycle.
		$guard = "\0guard\0row\0" . $memo;
		if ($this->questions->guard($guard)) {
			return [FormShape::empty(null)->withUnknownReason(UnknownReason::CYCLE), []];
		}

		$before = count($this->rowFiles);
		$this->questions->enterGuard($guard);
		try {
			[$row, $files] = $this->remembered(
				"\0row\0" . $memo,
				function () use ($expr, $lexical, $file, $entry, $stated): array {
					$before = count($this->rowFiles);
					$row = $this->tracedRow($expr, $lexical, $file, $entry, $stated);

					return [$row, array_slice($this->rowFiles, $before)];
				},
			);
		} finally {
			OutsideStratum::leave($this->questions);
		}

		if (count($this->rowFiles) === $before) {
			foreach ($files as $read) {
				$this->rowFiles[] = $read;
			}
		}

		return $row;
	}

	/**
	 * @return array{FormShape, list<ScopedSubmitter>}|null
	 */
	private function tracedRow(
		Expr $expr,
		ClassReflection $lexical,
		string $file,
		ClassReflection $entry,
		?string $stated
	): ?array
	{
		if ($expr instanceof StaticCall && !$expr->isPartialFunctionApplication()) {
			$expr = $expr->getArgs()[0]->value ?? null;
		}

		$closure = $expr instanceof Closure || $expr instanceof ArrowFunction ? $expr : null;
		$method = null;
		if ($closure === null) {
			[$entry, $method] = $this->rowMethod($expr, $entry) ?? [$entry, null];
			if ($method === null) {
				return null;
			}
		}

		if ($closure !== null) {
			$type = ($closure->params[0] ?? null) === null ? null : $closure->params[0]->type;
			$declared = $type instanceof Name ? $type->toString() : null;
		} else {
			$type = ($method->getParameters()[0] ?? null) === null ? null : $method->getParameters()[0]->getType();
			$declared = $type instanceof ReflectionNamedType ? $type->getName() : null;
		}

		$rowClass = ReplicatorRowClass::narrowest($this->reflectionProvider, [
			ReplicatorRowClass::rowClass($this->reflectionProvider, $declared),
			$stated,
		]) ?? Container::class;

		$rowId = ValueId::allocation($rowClass, $file, $expr === null ? 0 : $expr->getStartFilePos());
		$rowHooks = $this->hooks();
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$rowHooks,
			$entry,
		);
		$states = [new PathState([], new FormsTraceState(ComponentTreeState::empty()->withParent($rowId)))];
		$flow = $closure !== null
			? $composer->invokeClosure($closure, $lexical, $file, $states, null, [0 => [$rowId => true]])
			: $composer->invokeBound($method, [0 => [$rowId => true]], $states);
		if ($flow === null) {
			return null;
		}

		$joined = null;
		foreach (array_merge($flow->states(Flow::NEXT), $flow->states(Flow::RETURN)) as $state) {
			$domain = $state->getDomain();
			if ($domain instanceof FormsTraceState) {
				$next = $joined === null ? $domain : $joined->joinedWith($domain, '');
				$joined = $next instanceof FormsTraceState ? $next : null;
			}
		}

		foreach ([...$composer->getReadFiles(), ...$rowHooks->getReadFiles()] as $read) {
			$this->rowFiles[] = $read;
		}

		// A factory throwing on every path creates no row: any shape holds for it.
		if ($joined === null && $flow->buckets() === [Flow::THROW]) {
			return [FormShape::empty($rowClass), []];
		}

		return $joined === null ? null : $this->projection($rowHooks)->projectRow($joined, $rowId, $rowClass);
	}

	/**
	 * @return array{ClassReflection, ReflectionMethod}|null
	 */
	private function rowMethod(?Expr $expr, ClassReflection $entry): ?array
	{
		$name = null;
		if (
			$expr instanceof Array_
			&& count($expr->items) === 2
			&& $expr->items[0]->value instanceof Variable
			&& $expr->items[0]->value->name === 'this'
			&& $expr->items[1]->value instanceof String_
		) {
			$name = $expr->items[1]->value->value;
		} elseif (
			$expr instanceof MethodCall
			&& $expr->isFirstClassCallable()
			&& $expr->var instanceof Variable
			&& $expr->var->name === 'this'
			&& $expr->name instanceof Identifier
		) {
			$name = $expr->name->toString();
		} elseif ($expr instanceof New_ && $expr->class instanceof Name) {
			$class = $expr->class->toString();
			if (!$this->reflectionProvider->hasClass($class)) {
				return null;
			}

			$entry = $this->reflectionProvider->getClass($class);
			$name = '__invoke';
		}

		$native = $entry->getNativeReflection();
		if ($name === null || !$native->hasMethod($name)) {
			return null;
		}

		$method = $native->getMethod($name);

		return $method->isAbstract() ? null : [$entry, $method];
	}

	/**
	 * @return list<string>
	 */
	private function takeRowFiles(): array
	{
		$files = $this->rowFiles;
		$this->rowFiles = [];

		return $files;
	}

	private function values(): FieldValues
	{
		return $this->values ??= new FieldValues(
			$this->catalog,
			new NetteEffectiveControlValueTypeResolver($this->catalog),
			$this->reflectionProvider,
		);
	}

	/**
	 * @param list<string> $files
	 * @return list<string>
	 */
	private function firstParty(array $files): array
	{
		$firstParty = [];
		foreach ($files as $file) {
			if ($this->boundary->isFirstParty($file)) {
				$firstParty[$file] = $file;
			}
		}

		$firstParty = array_values($firstParty);
		sort($firstParty);

		return $firstParty;
	}

}
