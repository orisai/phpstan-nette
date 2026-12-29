<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use Nette\Application\UI\Multiplier;
use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Tree\ChildAnswer;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\Component\Tree\ComponentContent;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTree;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeTraceHooks;
use OriPhpstan\Nette\NetteTracing\HierarchyOverrides;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Nette\NetteTracing\SubclassUniverse;
use OriPhpstan\Trace\Compose\Composer;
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
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\TypeCombinator;
use function array_intersect_key;
use function array_keys;
use function array_merge;
use function array_slice;
use function array_values;
use function count;
use function implode;
use function in_array;
use function sort;
use function sprintf;
use function strtolower;

/**
 * The component tree traced per class: an object of the class runs its constructor, then the read of the path runs as
 * the component model runs it, a name at a time, without throwing, so that a name held on some paths only stays maybe.
 */
final class TracedComponentChildren implements ComponentChildren
{

	private const UNKNOWN_CLASS = 'the class of a container on the path is not known';

	/**
	 * The key prefix of an answer for the class's own objects.
	 */
	private const EXACT = "exact\0";

	private ReflectionProvider $reflectionProvider;

	private MethodSummaries $summaries;

	private CallResolver $calls;

	private VendorBoundary $boundary;

	private NetteModel $nette;

	private DeclarationMemo $memo;

	/** @var array<string, ChildAnswer|false> */
	private array $answers = [];

	/** @var array<string, array{int, ChildAnswer|null, list<string>}> */
	private array $provisional = [];

	private OpenQuestions $questions;

	/** @var array<string, list<string>> */
	private array $cutOf = [];

	private ?ChildAnswerStore $store;

	/** @var array<string, array{array<string, true>, array<string, true>}> */
	private array $dependencies = [];

	/** @var list<string> */
	private array $traced = [];

	private ?Finality $finality;

	private ?AbsentSymbols $absentSymbols;

	private SubclassUniverse $subclasses;

	/**
	 * @param list<string> $firstPartyPaths
	 * @param array<string, list<string>> $earlyTerminatingMethodCalls
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		MethodSummaries $summaries,
		array $firstPartyPaths,
		array $earlyTerminatingMethodCalls = [],
		?ChildAnswerStore $store = null,
		?OpenQuestions $questions = null,
		?Finality $finality = null,
		?AbsentSymbols $absentSymbols = null
	)
	{
		$this->absentSymbols = $absentSymbols;
		$this->finality = $finality;
		$this->subclasses = new SubclassUniverse($finality, $summaries);
		$this->questions = $questions ?? new OpenQuestions();
		$this->reflectionProvider = $reflectionProvider;
		$this->store = $store;
		$this->summaries = $summaries;
		$this->calls = new CallResolver();
		$this->boundary = VendorBoundary::ofPaths($firstPartyPaths);
		$this->nette = new NetteModel($earlyTerminatingMethodCalls);
		$this->memo = new DeclarationMemo();
	}

	/**
	 * The answer depends on the resolution of the name asked, whichever name it resolves to.
	 */
	public function childOf(string $ownerClass, string $path): ?ChildAnswer
	{
		return $this->answerOf($ownerClass, $path, false);
	}

	/**
	 * The answer for an object of exactly the class: a call of the path's factory or createComponent() on the traced
	 * object runs the class's own, and its subclasses are not joined.
	 */
	public function exactChildOf(string $ownerClass, string $path): ?ChildAnswer
	{
		return $this->answerOf($ownerClass, $path, true);
	}

	private function answerOf(string $ownerClass, string $path, bool $exact): ?ChildAnswer
	{
		$aliases = $this->subclasses->aliasDependency($ownerClass);
		$ownerClass = $this->subclasses->canonical($ownerClass);
		$key = ($exact ? self::EXACT : '') . $ownerClass . "\0" . $path;
		$answer = $this->questions->settling(
			fn (): array => $this->childOfOnce($key, $ownerClass, $path, $exact),
			"tree\0" . $key,
		);

		return $answer === null || $aliases === null ? $answer : $answer->withValueDependency($aliases);
	}

	/**
	 * @return array{ChildAnswer|null, bool}
	 */
	private function childOfOnce(string $key, string $ownerClass, string $path, bool $exact): array
	{
		if ($this->questions->ask("tree\0" . $key)) {
			return [null, false];
		}

		if (isset($this->answers[$key])) {
			$this->questions->reuse($this->cutOf[$key] ?? []);

			return [$this->answers[$key] === false ? null : $this->answers[$key], false];
		}

		$generation = $this->questions->generation();
		if (
			isset($this->provisional[$key])
			&& $this->provisional[$key][0] === $generation
			&& $this->questions->valid($this->provisional[$key][2])
		) {
			$this->questions->reuse($this->cutOf[$key] ?? []);
			$this->questions->taint($this->provisional[$key][2]);

			return [$this->provisional[$key][1], false];
		}

		$stored = $this->store !== null ? $this->store->load($key) : null;
		if ($stored !== null) {
			$this->dependencies[$key] = [$stored[1], $stored[2]];

			return [$this->answers[$key] = $stored[0], false];
		}

		$this->questions->enter("tree\0" . $key);
		$this->questions->computing('tree answer');
		$files = [];
		$absent = [];
		try {
			$answer = $this->compute($ownerClass, $path, $files, $absent, $exact);
		} finally {
			[$settled] = $this->questions->leave();
		}

		if ($answer !== null && $this->absentSymbols !== null) {
			$answer = $answer->withValueDependencies($this->absentSymbols->namedIn($answer->getReadFiles()));
		}

		$taint = $this->questions->lastTaint();
		$this->dependencies[$key] = [$files, $absent];
		$cut = [];
		foreach ($this->questions->lastCut() as $question) {
			if ($question !== "tree\0" . $key) {
				$cut[] = $question;
			}
		}

		if ($cut === []) {
			unset($this->cutOf[$key]);
		} else {
			$this->cutOf[$key] = $cut;
		}

		if (!$settled) {
			$this->provisional[$key] = [$generation, $answer, $taint];

			return [$answer, true];
		}

		$this->answers[$key] = $answer ?? false;
		if ($answer !== null && $this->store !== null && $this->questions->lastStorable("tree\0" . $key)) {
			$this->store->save($key, $answer, $files, $absent);
		}

		return [$answer, false];
	}

	/**
	 * The trees this process traced, each a class and a path read on it, in the order traced.
	 *
	 * @return list<string>
	 */
	public function getTraced(): array
	{
		return $this->traced;
	}

	/**
	 * Runs the body holding a dumpTrace() call with the hooks of the tree trace, the dump attached; it answers no child
	 * and is counted in no statistic.
	 */
	public function traceForDump(Scope $scope, DumpedTrace $trace): bool
	{
		$file = $scope->getFile();
		$function = $scope->getFunction();
		$class = $function instanceof MethodReflection && $scope->isInClass()
			? $scope->getClassReflection()
			: Composer::freeClass($this->reflectionProvider);
		$hooks = new ComponentTreeTraceHooks(
			$this->reflectionProvider,
			$this->nette,
			[],
			null,
			$this->memo,
			null,
			null,
			new HierarchyOverrides($this->finality, $this->boundary, null, null),
			$this->summaries,
		);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			$class,
		);
		$states = $trace->paths([new PathState([], ComponentTreeState::empty()->withParent(ValueId::ENTRY))]);
		if ($function instanceof MethodReflection && $scope->isInClass()) {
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

		$trace->attach($composer, $hooks);
		if ($function === null) {
			$composer->invokeScript($node, $file, $file, $states);
		} else {
			$composer->invokeFunction($function->getName(), $file, $node, $states);
		}

		return true;
	}

	/**
	 * The answer with the class hierarchy values its traces and the answers it read rest on.
	 *
	 * @param array<string, true> $files
	 * @param array<string, true> $absent
	 */
	private function compute(string $ownerClass, string $path, array &$files, array &$absent, bool $exact): ?ChildAnswer
	{
		$values = [];
		$tips = [];
		$answer = $this->computeAnswer($ownerClass, $path, $files, $absent, $values, $tips, $exact);
		if ($answer !== null && !$exact) {
			$answer = $this->joinedWithSubclasses($ownerClass, $path, $answer, $files, $absent, $values, $tips);
		}

		if ($answer === null || ($values === [] && $tips === [])) {
			return $answer;
		}

		return new ChildAnswer(
			$answer->getClasses(),
			$answer->getPresence(),
			$answer->getOpenReasons(),
			$answer->getReadFiles(),
			$answer->getPresenceIfClosed(),
			$answer->getInstanceClasses(),
			$answer->isCreated(),
			array_values($values),
			array_values($tips),
			$answer->isCreatingEveryChild(),
			$answer->getContents(),
		);
	}

	/**
	 * @param array<string, true> $files
	 * @param array<string, true> $absent
	 * @param array<string, array{string, string}> $values
	 * @param array<string, string> $tips
	 */
	private function computeAnswer(
		string $ownerClass,
		string $path,
		array &$files,
		array &$absent,
		array &$values,
		array &$tips,
		bool $exact
	): ?ChildAnswer
	{
		if (!$this->reflectionProvider->hasClass($ownerClass)) {
			$absent[$ownerClass] = true;

			return null;
		}

		$class = $this->reflectionProvider->getClass($ownerClass);
		$segments = ComponentPath::split($path);
		foreach ($segments as $segment) {
			if (!ComponentPath::isValidSegment($segment)) {
				return null;
			}
		}

		$this->read($class, $files);
		foreach ($class->getParents() as $ancestor) {
			$this->read($ancestor, $files);
		}

		foreach ($class->getTraits(true) as $trait) {
			$this->read($trait, $files);
		}

		if (!$class->is(IContainer::class)) {
			return null;
		}

		[$tree, $hooks] = $this->traced($class, $segments, $files, $values, $tips, $exact);
		if ($tree === null) {
			return new ChildAnswer([], Certainty::NEVER, [], $this->firstParty($files));
		}

		$parents = [ValueId::ENTRY => $class->getName()];
		$presence = Certainty::HAPPENS;
		$reasons = [];
		$classes = [];
		$instance = [];
		$instanceClosed = true;
		$created = true;
		$creating = true;
		foreach ($segments as $index => $segment) {
			$last = $index === count($segments) - 1;
			$next = [];
			$step = null;
			if ($presence === Certainty::HAPPENS) {
				$reasons = [];
			}

			foreach ($parents as $parent => $parentClass) {
				if ($last) {
					$instance[$parentClass] = true;
					$instanceClosed = $instanceClosed && $tree->tracks($parent) && $tree->openReasons($parent) === [];
				}

				if (!$tree->tracks($parent)) {
					$created = false;
					$innerPath = implode('-', array_slice($segments, $index));
					$inner = $this->childOf($parentClass, $innerPath);
					$innerKey = $parentClass . "\0" . $innerPath;
					$files += $this->dependencies[$innerKey][0] ?? [];
					$absent += $this->dependencies[$innerKey][1] ?? [];
					foreach ($inner === null ? [] : $inner->getValueDependencies() as $value) {
						$values[$value[0] . "\0" . $value[1]] = $value;
					}

					foreach ($inner === null ? [] : $inner->getClosedTips() as $tip) {
						$tips[$tip] = $tip;
					}

					if ($inner === null) {
						return new ChildAnswer(
							[],
							Certainty::UNKNOWN,
							self::merged($reasons, [self::UNKNOWN_CLASS]),
							$this->firstParty($files),
						);
					}

					foreach ($inner->getClasses() as $innerClass) {
						$classes[$innerClass] = true;
					}

					foreach ($inner->getReadFiles() as $file) {
						$files[$file] = true;
					}

					$creating = $creating && $inner->isCreatingEveryChild();
					$step = $step === null ? $inner->getPresence() : self::joined($step, $inner->getPresence());
					$reasons = self::merged($reasons, $inner->getOpenReasons());

					continue;
				}

				$childPresence = $tree->presence($parent, $segment);
				$step = $step === null ? $childPresence : self::joined($step, $childPresence);
				$reasons = self::merged(
					$reasons,
					$parentClass === Multiplier::class && $childPresence === Certainty::HAPPENS
						? []
						: $tree->reasonsOfRead($parent),
				);
				$held = $tree->held($parent, $segment);
				$creating = $creating && (!$last || $hooks->createEveryChild($held));
				$unknown = $held === [];
				foreach ($held as $id => $_) {
					if (ValueId::isAllocation($id)) {
						$next[$id] = ValueId::allocatedClass($id);
					} else {
						$unknown = true;
					}
				}

				$created = $created && !$unknown;
				$declared = $unknown ? $hooks->classesOfMultiplier($parent) : [];
				if ($unknown && $declared === []) {
					$declared = $this->declaredClasses($parentClass, $segment, $files, $absent);
				}

				$child = ComponentTree::childId($parent, $segment);
				foreach ($child === null ? [] : $declared as $declaredClass) {
					$next[$child . "\0" . $declaredClass] = $declaredClass;
				}

				if ($unknown && $declared === [] && !$last) {
					return new ChildAnswer(
						[],
						Certainty::UNKNOWN,
						self::merged($reasons, [self::UNKNOWN_CLASS]),
						$this->firstParty($files),
					);
				}
			}

			$presence = self::chained($presence, $step);
			if ($last || $presence === Certainty::NEVER || $next === []) {
				foreach ($next as $childClass) {
					$classes[$childClass] = true;
				}

				break;
			}

			$parents = $next;
		}

		$closed = count($segments) === 1 && $tree->openReasons(ValueId::ENTRY) === [ComponentTreeState::LATER]
			? $tree->presenceUnless(ValueId::ENTRY, $segments[0], ComponentTreeState::LATER)
			: null;
		if (count($segments) > 1 && $instance !== [] && $instanceClosed && $presence === Certainty::NEVER) {
			// The child holding the last name may get it after the read created it: from its class's own later methods,
			// through a read of the path elsewhere, from code it is handed to.
			return new ChildAnswer(
				self::sorted($classes),
				Certainty::MAYBE,
				[ComponentTreeState::LATER],
				$this->firstParty($files),
				Certainty::NEVER,
				self::sorted($instance),
			);
		}

		return new ChildAnswer(
			self::sorted($classes),
			$presence,
			$reasons,
			$this->firstParty($files),
			$closed,
			[],
			$created && $classes !== [],
			[],
			[],
			$creating && $classes !== [],
			$exact && count($segments) === 1
				? $this->contents(
					$tree,
					$tree->held(ValueId::ENTRY, $segments[0]),
					$presence,
					$segments[0],
					self::sorted($classes),
				)
				: [],
		);
	}

	/**
	 * A component the tree holds as one of the objects, and what each of them holds, down to the first that is not
	 * there for certain.
	 *
	 * @param array<string, true> $held
	 * @param Certainty::* $presence
	 * @param list<string> $declared the classes one the tree does not know may be of
	 * @param array<string, true> $above
	 * @return list<ComponentContent>
	 */
	private function contents(
		ComponentTreeState $tree,
		array $held,
		string $presence,
		string $path,
		array $declared = [],
		array $above = []
	): array
	{
		$classes = [];
		$names = [];
		$known = $held !== [];
		$closed = $known;
		foreach ($held as $id => $_) {
			$known = $known && ValueId::isAllocation($id);
			$closed = $closed && $tree->tracks($id) && $tree->openReasons($id) === [];
			if ($known) {
				$classes[ValueId::allocatedClass($id)] = true;
				$names += $tree->children($id);
			}
		}

		$contents = [new ComponentContent($path, $presence, $known ? self::sorted($classes) : $declared, $closed)];
		if (!$known || $presence !== Certainty::HAPPENS || array_intersect_key($held, $above) !== []) {
			return $contents;
		}

		foreach ($names as $name => $_) {
			$name = (string) $name;
			if (ComponentTreeState::isGuarded($name)) {
				continue;
			}

			$inner = Certainty::HAPPENS;
			$first = true;
			$children = [];
			foreach ($held as $id => $_) {
				$one = $tree->presence($id, $name);
				$inner = $first ? $one : self::joined($inner, $one);
				$first = false;
				$children += $tree->held($id, $name);
			}

			$contents = [
				...$contents,
				...$this->contents($tree, $children, $inner, $path . '-' . $name, [], $above + $held),
			];
		}

		return $contents;
	}

	/**
	 * The class's answer joined with those of its concrete scanned subclasses that may answer the path's first name
	 * differently: as they are in a closed project, strictly (a subclass may only take a name away) in an open one.
	 *
	 * @param array<string, true> $files
	 * @param array<string, true> $absent
	 * @param array<string, array{string, string}> $values
	 * @param array<string, string> $tips
	 */
	private function joinedWithSubclasses(
		string $ownerClass,
		string $path,
		ChildAnswer $answer,
		array &$files,
		array &$absent,
		array &$values,
		array &$tips
	): ChildAnswer
	{
		$class = $this->reflectionProvider->getClass($ownerClass);
		$file = $class->getFileName();
		if (
			$class->isFinalByKeyword()
			|| $class->isAnonymous()
			|| $class->isEnum()
			|| $file === null
			|| !$this->boundary->isFirstParty($file)
		) {
			return $answer;
		}

		$dependency = $this->subclasses->dependency($class);
		if ($dependency === null) {
			return $answer;
		}

		$values[$dependency[0] . "\0" . $dependency[1]] = $dependency;
		$factory = ContainerLazyRead::factoryMethodFor(ComponentPath::split($path)[0]);
		$methods = ['createcomponent', '__construct'];
		if ($factory !== null) {
			$methods[] = strtolower($factory);
		}

		$strict = !$this->subclasses->isClosedProject();
		$joinsOnly = !$strict && $class->isAbstract();
		$changing = $joinsOnly
			? $this->subclasses->concreteSubclassesOf($class)
			: $this->subclasses->changingSubclassesOf($class, $methods);
		if ($changing === null || ($joinsOnly && $changing[0] === [] && !$changing[1])) {
			return $answer;
		}

		$own = $answer->getPresence();
		$classes = [];
		foreach ($joinsOnly ? [] : $answer->getClasses() as $answerClass) {
			$classes[$answerClass] = true;
		}

		$subclasses = [];
		$creating = $answer->isCreatingEveryChild();
		foreach ($changing[0] as $subclass) {
			$inner = $this->childOf($subclass, $path);
			$innerKey = $subclass . "\0" . $path;
			$files += $this->dependencies[$innerKey][0] ?? [];
			$absent += $this->dependencies[$innerKey][1] ?? [];
			foreach ($inner === null ? [] : $inner->getValueDependencies() as $value) {
				$values[$value[0] . "\0" . $value[1]] = $value;
			}

			foreach ($inner === null ? [] : $inner->getClosedTips() as $tip) {
				$tips[$tip] = $tip;
			}

			foreach ($inner === null ? [] : $inner->getReadFiles() as $file) {
				$files[$file] = true;
			}

			$subclasses[$subclass] = $inner;
			$creating = $creating && $inner !== null && $inner->isCreatingEveryChild();
			foreach ($inner === null || $strict ? [] : $inner->getClasses() as $innerClass) {
				$classes[$innerClass] = true;
			}
		}

		if ($changing[1]) {
			$subclasses['class@anonymous'] = null;
		}

		$presence = $joinsOnly ? null : $own;
		$ifClosed = $joinsOnly ? null : self::closedOf($answer);
		$closedKnown = true;
		$instance = [];
		foreach ($joinsOnly ? [] : $answer->getInstanceClasses() as $instanceClass) {
			$instance[$instanceClass] = true;
		}

		$reasons = [];
		$differs = $joinsOnly;
		foreach ($subclasses as $subclass => $inner) {
			$subclassPresence = $inner === null ? Certainty::UNKNOWN : $inner->getPresence();
			$subclassIfClosed = $inner === null ? null : self::closedOf($inner);
			foreach ($inner === null ? [] : $inner->getInstanceClasses() as $instanceClass) {
				$instance[$instanceClass] = true;
			}

			if ($joinsOnly && $subclassIfClosed === null) {
				$reasons = self::merged($reasons, $inner === null ? [] : $inner->getOpenReasons());
			}

			$closedKnown = $closedKnown && $subclassIfClosed !== null && ($presence === null || $ifClosed !== null);
			if ($presence === null) {
				$presence = $subclassPresence;
				$ifClosed = $subclassIfClosed;

				continue;
			}

			if ($closedKnown && $ifClosed !== null) {
				$ifClosed = $strict
					? self::strictlyJoined($ifClosed, $subclassIfClosed)
					: self::joined($ifClosed, $subclassIfClosed);
			}

			$next = $strict
				? self::strictlyJoined($presence, $subclassPresence)
				: self::joined($presence, $subclassPresence);
			if ($next === $presence && $subclassPresence === $presence) {
				continue;
			}

			if ($next === $presence && $strict) {
				continue;
			}

			$differs = true;
			$reasons = self::merged($reasons, [
				sprintf(
					$presence === Certainty::HAPPENS ? 'the subclass %s may not hold it' : 'the subclass %s may hold it',
					$subclass,
				),
			]);
			$presence = $next;
		}

		if (!$differs || $presence === null) {
			return $answer->withCreatingEveryChild($creating && !$changing[1]);
		}

		return new ChildAnswer(
			self::sorted($classes),
			$presence,
			$presence === Certainty::HAPPENS || $presence === Certainty::NEVER ? [] : $reasons,
			$this->firstParty($files),
			$closedKnown && $presence === Certainty::MAYBE && ($ifClosed === Certainty::HAPPENS || $ifClosed === Certainty::NEVER)
				? $ifClosed
				: null,
			self::sorted($instance),
		);
	}

	/**
	 * The presence were the map closed after the constructor: the answer's own where the adds decide, its presence
	 * where it is certain anyway; a joined answer keeps it only where certain.
	 *
	 * @return Certainty::*|null null otherwise
	 */
	private static function closedOf(ChildAnswer $answer): ?string
	{
		$presence = $answer->getPresence();

		return $answer->getPresenceIfClosed()
			?? ($presence === Certainty::HAPPENS || $presence === Certainty::NEVER ? $presence : null);
	}

	/**
	 * A subclass read strictly: it may take away what the class holds, never add what the class lacks.
	 *
	 * @param Certainty::* $own
	 * @param Certainty::* $subclass
	 * @return Certainty::*
	 */
	private static function strictlyJoined(string $own, string $subclass): string
	{
		return $own === Certainty::HAPPENS && $subclass !== Certainty::HAPPENS ? Certainty::MAYBE : $own;
	}

	/**
	 * @param array<string, true> $files
	 */
	private function read(ClassReflection $class, array &$files): void
	{
		$file = $class->getFileName();
		if ($file !== null) {
			$files[$file] = true;
		}
	}

	/**
	 * @param array<string, true> $files
	 * @return list<string>
	 */
	private function firstParty(array $files): array
	{
		$firstParty = [];
		foreach ($files as $file => $_) {
			if ($this->boundary->isFirstParty($file)) {
				$firstParty[] = $file;
			}
		}

		sort($firstParty);

		return $firstParty;
	}

	/**
	 * The tree an object of the class holds after its constructor and a read of the path, joined over the paths
	 * returning from the read, null when no path does, with the hooks that traced it.
	 *
	 * @param non-empty-list<string> $segments
	 * @param array<string, true> $files
	 * @param array<string, array{string, string}> $values
	 * @param array<string, string> $tips
	 * @return array{ComponentTreeState|null, ComponentTreeTraceHooks}
	 */
	private function traced(
		ClassReflection $class,
		array $segments,
		array &$files,
		array &$values,
		array &$tips,
		bool $exact
	): array
	{
		$this->traced[] = ($exact ? self::EXACT : '') . $class->getName() . "\0" . implode('-', $segments);
		$factory = ContainerLazyRead::factoryMethodFor($segments[0]);
		$factories = $factory === null ? ['createcomponent'] : ['createcomponent', strtolower($factory)];
		$overrides = new HierarchyOverrides(
			$this->finality,
			$this->boundary,
			null,
			$exact ? [$class->getName(), $factories] : null,
		);
		$hooks = new ComponentTreeTraceHooks(
			$this->reflectionProvider,
			$this->nette,
			[],
			null,
			$this->memo,
			null,
			null,
			$overrides,
			$this->summaries,
		);
		$composer = new Composer(
			$this->reflectionProvider,
			$this->summaries,
			$this->calls,
			$this->boundary,
			$hooks,
			$class,
		);
		$states = [new PathState([], ComponentTreeState::empty()->withParent(ValueId::ENTRY))];
		$constructor = $class->getNativeReflection()->getConstructor();
		if ($constructor !== null) {
			$flow = $composer->invoke($constructor, $states);
			$states = array_merge($flow->states(Flow::NEXT), $flow->states(Flow::RETURN));
		}

		$later = [];
		foreach ($states as $state) {
			$tree = $state->getDomain();
			if ($tree instanceof ComponentTreeState) {
				$later[] = $state->withDomain($tree->withOpened(ValueId::ENTRY, ComponentTreeState::LATER));
			}
		}

		$program = [];
		$read = new Variable('this');
		foreach ($segments as $segment) {
			$read = new MethodCall(
				$read,
				new Identifier('getComponent'),
				[new Arg(new String_($segment)), new Arg(new ConstFetch(new Name('false')))],
			);
			$program[] = new CallSite($read);
		}

		$frame = new Frame($class, $class, 'entry', '', 'entry', new ClassMethod('entry'));
		$tree = null;
		foreach ($composer->program($program, $frame, $later)->states(Flow::NEXT) as $state) {
			$domain = $state->getDomain();
			if ($domain instanceof ComponentTreeState) {
				$joined = $tree === null ? $domain : $tree->joinedWith($domain, '');
				$tree = $joined instanceof ComponentTreeState ? $joined : null;
			}
		}

		foreach ([...$composer->getReadFiles(), ...$hooks->getReadFiles()] as $file) {
			$files[$file] = true;
		}

		foreach ($overrides->getValueDependencies() as $value) {
			$values[$value[0] . "\0" . $value[1]] = $value;
		}

		foreach ($overrides->getTips() as $tip) {
			$tips[$tip] = $tip;
		}

		return [
			$tree !== null && $composer->getSpent() !== null
				? $tree->withEveryOpened(ComponentTreeState::BUDGET)
				: $tree,
			$hooks,
		];
	}

	/**
	 * The classes the factory the name reads declares it returns, its PHPDoc included, resolved on the class asking.
	 *
	 * @param array<string, true> $files
	 * @param array<string, true> $absent
	 * @return list<string>
	 */
	private function declaredClasses(string $className, string $name, array &$files, array &$absent): array
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			// @codeCoverageIgnoreStart reached only for a parent of a class reflection found
			$absent[$className] = true;

			return [];
			// @codeCoverageIgnoreEnd
		}

		$class = $this->reflectionProvider->getClass($className);
		$factory = ContainerLazyRead::factoryOf($class->getNativeReflection(), $name) === Certainty::UNKNOWN
			? 'createComponent'
			: ContainerLazyRead::factoryMethodFor($name);
		if ($factory === null || !$class->hasNativeMethod($factory)) {
			return [];
		}

		$method = $class->getNativeMethod($factory);
		$this->read($method->getDeclaringClass(), $files);

		return TypeCombinator::removeNull($method->getVariants()[0]->getReturnType())->getObjectClassNames();
	}

	/**
	 * @param Certainty::* $left
	 * @param Certainty::* $right
	 * @return Certainty::*
	 */
	private static function joined(string $left, string $right): string
	{
		if ($left === Certainty::UNKNOWN || $right === Certainty::UNKNOWN) {
			return Certainty::UNKNOWN;
		}

		return $left === $right ? $left : Certainty::MAYBE;
	}

	/**
	 * The presence of a child of a child: there only when both are.
	 *
	 * @param Certainty::* $outer
	 * @param Certainty::* $inner
	 * @return Certainty::*
	 */
	private static function chained(string $outer, string $inner): string
	{
		if ($outer === Certainty::NEVER || $inner === Certainty::NEVER) {
			return Certainty::NEVER;
		}

		if ($outer === Certainty::UNKNOWN || $inner === Certainty::UNKNOWN) {
			return Certainty::UNKNOWN;
		}

		return $outer === Certainty::HAPPENS && $inner === Certainty::HAPPENS ? Certainty::HAPPENS : Certainty::MAYBE;
	}

	/**
	 * @param list<string> $left
	 * @param list<string> $right
	 * @return list<string>
	 */
	private static function merged(array $left, array $right): array
	{
		foreach ($right as $reason) {
			if (!in_array($reason, $left, true)) {
				$left[] = $reason;
			}
		}

		return $left;
	}

	/**
	 * @param array<string, true> $classes
	 * @return list<string>
	 */
	private static function sorted(array $classes): array
	{
		$sorted = array_keys($classes);
		sort($sorted);

		return $sorted;
	}

}
