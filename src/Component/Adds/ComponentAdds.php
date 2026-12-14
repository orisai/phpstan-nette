<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use Nette\Application\IPresenter;
use Nette\Application\UI\Component as ApplicationComponent;
use Nette\ComponentModel\Component as ModelComponent;
use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use Nette\Forms\Container as FormsContainer;
use Nette\Forms\Control as FormsControl;
use Nette\Forms\Form as FormsForm;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Tree\ChildAdds;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\Component\Tree\ComponentRemovals;
use OriPhpstan\Nette\Support\ComponentModelPackages;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\PackageType;
use OriPhpstan\Trace\Support\TestCode;
use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Generic\TemplateType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\StaticType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use Throwable;
use function array_diff_key;
use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_merge;
use function array_shift;
use function array_slice;
use function array_values;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_file;
use function is_int;
use function is_string;
use function ltrim;
use function method_exists;
use function pack;
use function preg_match;
use function realpath;
use function rtrim;
use function serialize;
use function sha1;
use function sprintf;
use function str_replace;
use function strlen;
use function strncmp;
use function strpos;
use function strrpos;
use function strtolower;
use function substr;
use function usort;
use const DIRECTORY_SEPARATOR;
use const PHP_VERSION_ID;

/**
 * @phpstan-type Accepts true|array{bool, list<string>|bool|null}|null
 * @phpstan-type Parameters list<array{string, bool, bool, list<string>|bool|null}>
 * @phpstan-type MethodSummary list<array{string, Parameters|null}>
 * @phpstan-type Value array{0: bool, 1: list<string>, 2: list<string>, 3?: true, 4?: true, 5?: list<string>}
 * @phpstan-type Passed array{string, list<string>}
 * @phpstan-type Passes array{'=', string, array<int, array<string, Value|null>>}|array{'static', string}|array{'any'}
 * @phpstan-type Ref array{string, int, string, string, list<string>}
 * @phpstan-type FedParameter array{0: string, 1: int, 2: list<string>|null, 3?: true, 4?: true}
 * @phpstan-type Resolved array{bool, list<string>, list<string>, string|null, bool, list<array{string, Accepts}>|null, string|false|null, list<Ref>, Passes|null, bool, bool, 11?: true, 12?: true, 13?: list<string>, 14?: true, 15?: non-empty-list<FedParameter>}
 * @phpstan-type PendingProfile array{Profile, bool, list<string>, array<string, MethodSummary>}
 * @phpstan-type SubclassProfile array{list<string>, list<string>, bool}
 * @phpstan-type FluentOverrides array{list<string>, list<string>}
 * @phpstan-type FileFacts array{string, string|null, array<int, array{ComponentAdd, array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}|null, 2?: Resolved}|string>, list<list<list<string>>>|null, list<Resolved|null>|null}
 * @phpstan-import-type Profile from ClassProfiles
 * @phpstan-import-type AddData from ComponentAdd
 * @phpstan-import-type PropertyWrite from ComponentAddExtractor
 * @phpstan-import-type Argument from ComponentRemovals
 * @phpstan-import-type Declaration from DeclaredHierarchy
 */
// Whether first-party code can add a child of a name to an object that may be of a class after its constructor: an add
// of that name or of a name that is not a literal on a receiver that may be of the class (one of its ancestors or
// subtypes), the object handed to code the index does not read whose parameter accepts it, a first-party subclass
// declaring the factory of the name or overriding createComponent(), and an ancestor or trait outside first-party code
// and nette/*. Each answer is the reasons, none when nothing can, and a value of everything it matched.
final class ComponentAdds implements ChildAdds
{

	private const NETTE_FORM = 'Nette\Application\UI\Form';

	private const FORMS_CONTAINER = 'Nette\Forms\Container';

	private const MAX_REASONS = 3;

	private const LIBRARY = 'OriPhpstan\\Nette\\';

	private const REFLECTION_RUNNING = [
		'invoke',
		'invokeargs',
		'getclosure',
		'newinstance',
		'newinstanceargs',
		'setvalue',
		'setrawvalue',
		'setrawvaluewithoutlazyinitialization',
	];

	public const UNTYPED_RECEIVER = "\0untyped";

	public const OBJECT_RECEIVER = 'an object the analysis cannot type';

	// A static call on a class an expression names (`$grid::create()`): the syntax cannot tell which class, the types
	// of the expression may (ruling 2026-11-26).
	public const CLASS_RECEIVER = 'a static call on a class the analysis cannot type';

	private AddFacts $source;

	private ComponentChildren $children;

	private ReflectionProvider $reflectionProvider;

	/** @var list<string> */
	private array $paths = [];

	/** @var list<string> */
	private array $analysed = [];

	private string $root;

	private bool $project;

	private ComponentModelPackages $packages;

	private MethodImplementations $implementations;

	private Parser $parser;

	/** @var array<string, bool> */
	private array $returningThis = [];

	/** @var array<string, true> the first-party files whose bodies decided a fluent call */
	private array $bodiesRead = [];

	/** @var array<string, true>|null */
	private ?array $fluentHops = null;

	/** @var array<string, bool> */
	private array $brokenHops = [];

	/** @var list<array{string, FluentOverrides|null}>|null */
	private ?array $overrides = null;

	private TestCode $testCode;

	private ?DeclaredHierarchy $hierarchy = null;

	/** @var array<int, FileFacts> */
	private array $facts = [];

	private bool $read = false;

	/** @var array<string, Type|null> */
	private array $originTypes = [];

	/** @var array<string, list<array{string, list<ParameterReflection>|null}>> */
	private array $callees = [];

	/** @var array<string, true> the calls whose receiver's declared type does not declare the method */
	private array $implemented = [];

	private int $enumerations = 0;

	/** @var array<string, array{list<string>, string}> */
	private array $answers = [];

	/** @var array<string, array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}|false> */
	private array $passed = [];

	private bool $local = false;

	private JudgementStatistics $statistics;

	private ?OpenQuestions $questions;

	private ?Finality $finality;

	/** @var list<array{string, SubclassProfile|null}>|null */
	private ?array $candidates = null;

	/** @var array{list<Declaration>, array<string, true>}|null */
	private ?array $running = null;

	/** @var array{array<string, list<array{int, int}>>, list<array{int, int}>}|null */
	private ?array $atomIndex = null;

	/** @var list<Ref>|null */
	private ?array $refs = null;

	/** @var array<string, list<Value>> */
	private array $passedValues = [];

	/** @var (callable(): void)|null */
	private $beforeReflection = null;

	private ?string $traitUser = null;

	/** @var array<string, Resolved> */
	private array $joined = [];

	/** @var array<string, bool> */
	private array $evidence = [];

	/** @var array<string, array{Resolved, array<string, Profile>}> */
	private array $userResolutions = [];

	private ?Instances $instances = null;

	/** @var array<string, list<array{string, ComponentAdd|null}>> */
	private array $every = [];

	/** @var array<string, list<string>> */
	private array $rootAncestors = [];

	/** @var array<string, bool|null> null while judged */
	private array $properties = [];

	private int $propertyCycles = 0;

	private int $propertyDepth = 0;

	/** @var array<string, list<PropertyWrite>> */
	private array $propertyWrites = [];

	/** @var array<string, list<FedParameter>> */
	private array $feds = [];

	/** @var array<int, list<ComponentAdd>> the calls of methods and functions of each file no worker analysed */
	private array $hands = [];

	/**
	 * @param list<string> $firstPartyPaths
	 * @param list<string> $analysedPaths
	 */
	public function __construct(
		AddFacts $index,
		ComponentChildren $children,
		ReflectionProvider $reflectionProvider,
		PackageType $packageType,
		array $firstPartyPaths,
		array $analysedPaths,
		string $projectRoot,
		ComponentModelPackages $packages,
		TestCode $testCode,
		Parser $parser,
		?OpenQuestions $questions = null,
		?Finality $finality = null
	)
	{
		$this->questions = $questions;
		$this->finality = $finality;
		$this->parser = $parser;
		$this->project = $packageType->get() === PackageType::PROJECT;
		$this->packages = $packages;
		$this->testCode = $testCode;
		$this->source = $index;
		$this->children = $children;
		$this->reflectionProvider = $reflectionProvider;
		foreach ($firstPartyPaths as $path) {
			$real = realpath($path);
			if ($real !== false) {
				$this->paths[] = $real;
			}
		}

		foreach ($analysedPaths as $path) {
			$real = realpath($path);
			if ($real !== false) {
				$this->analysed[] = $real;
			}
		}

		$this->root = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR;
		$this->implementations = new MethodImplementations($packages, $this->paths);
		$this->statistics = new JudgementStatistics();
	}

	public function statistics(): JudgementStatistics
	{
		return $this->statistics;
	}

	// The same judgement over other facts, nothing of this one's answers kept; a judgement that has to reflect calls
	// $beforeReflection first.

	/**
	 * @param (callable(): void)|null $beforeReflection
	 */
	public function withFacts(AddFacts $facts, ?callable $beforeReflection = null): self
	{
		$adds = clone $this;
		$adds->beforeReflection = $beforeReflection;
		$adds->refs = null;
		$adds->passedValues = [];
		$adds->traitUser = null;
		$adds->joined = [];
		$adds->evidence = [];
		$adds->source = $facts;
		$adds->hierarchy = null;
		$adds->facts = [];
		$adds->read = false;
		$adds->originTypes = [];
		$adds->callees = [];
		$adds->implemented = [];
		$adds->answers = [];
		$adds->passed = [];
		$adds->local = false;
		$adds->candidates = null;
		$adds->running = null;
		$adds->atomIndex = null;
		$adds->brokenHops = [];
		$adds->overrides = null;
		$adds->instances = null;
		$adds->rootAncestors = [];
		$adds->every = [];
		$adds->properties = [];
		$adds->propertyCycles = 0;
		$adds->propertyDepth = 0;
		$adds->feds = [];
		$adds->hands = [];

		return $adds;
	}

	// The judgement a worker makes of its own file's facts, which knows no other file.
	public function local(): self
	{
		$adds = $this->withFacts($this->source);
		$adds->local = true;

		return $adds;
	}

	// Whether a fact may give a reason for an object of any class, or a value to a constructor's parameter
	// (passedTo()): false only where the judgement drops it for every class, decided without the facts and declarations
	// of other files. A site whose receiver may be `mixed` of a component may widen what a call runs.
	public function mayGiveReason(ComponentAdd $add, bool $widening): bool
	{
		$any = new ObjectWithoutClassType();
		try {
			if ($add->getKind() === ComponentAdd::ADD) {
				return $this->writesComponent($add)
					&& ($this->mayBe($this->typeOf($add), $any) || $this->fedsOf($add) !== []);
			}

			$constructs = self::callsConstructor($add);
			if (!$constructs && self::callsOnThis($add) && $this->callees($add) === []) {
				return false;
			}

			$closed = !$widening && $this->handsNothing($add, $any);
			if ($closed && !$constructs) {
				return false;
			}

			$value = $this->typeOf($add);
			if ($constructs && $this->project && $value !== [[], []] && $this->mayRunOwnConstructor($add)) {
				return true;
			}

			return !$closed && ($this->mayBe($value, $any) || $this->fedsOf($add) !== []);
		} catch (NeedsEveryFile $e) {
			return true;
		}
	}

	// No code the call runs may take an object at the position (handedTo()).
	private function handsNothing(ComponentAdd $add, Type $any): bool
	{
		foreach ($this->callees($add) as [$target, $parameters]) {
			$takes = $target === self::NETTE_FORM
				? $add->getPosition() === 0 || $add->getArgumentName() === 'parent'
				: $target === self::UNTYPED_RECEIVER || $parameters === null || $this->accepts($parameters, $add, $any);
			if ($takes) {
				return false;
			}
		}

		return true;
	}

	// Whether a constructor's call may run the constructor of a class whose facts the run reads (constructsClass()).
	private function mayRunOwnConstructor(ComponentAdd $add): bool
	{
		$callee = $add->getCallee();
		if ($callee[0] === 'method' || strtolower($callee[1]) === 'static') {
			return true;
		}

		$class = $this->className($callee[1], $add->getClass());
		if ($class === null || !$this->reflectionProvider->hasClass($class)) {
			return false;
		}

		$constructor = $this->reflectionProvider->getClass($class)->getNativeReflection()->getConstructor();
		$file = $constructor === null ? false : $constructor->getDeclaringClass()->getFileName();

		return $file !== false && self::under($file, $this->analysed);
	}

	// What the end of the run needs of a fact it judges without reflection: whether its value may be any object, the
	// classes it may be an object of or of a subclass, the classes it is exactly, for an add the name it adds and
	// whether it is the construction of `$this`, for a hand the code its call runs with whether the parameter at the
	// position may take an object (any, and which classes) and the name a form constructor's call spells (false
	// where it calls none), the constructors' parameters whose callers the value is, what a constructor's call passes
	// to the parameters of the constructor it runs (passedTo(), narrowed to each parameter's declared types), and
	// whether the value is not known here (another file's types decide it, or a type ClassProfiles cannot describe);
	// the calls a value or a receiver no worker can type are null. The classes named are profiled.

	/**
	 * @param array<string, Profile> $profiles
	 * @return Resolved
	 */
	public function resolvedOf(ComponentAdd $add, array &$profiles): array
	{
		$this->refs = [];
		$feds = [];
		try {
			$value = $this->typeOf($add);
			$refs = $this->collectedRefs();
			$feds = $this->fedsOf($add);
		} catch (NeedsEveryFile $e) {
			$value = null;
			$refs = [];
		} finally {
			$this->refs = null;
		}

		$described = $value === null ? null : $this->described($value, $profiles);
		$owner = $add->getClass();
		$traited = $this->project
			&& $owner !== null
			&& $this->reflectionProvider->hasClass($owner)
			&& $this->reflectionProvider->getClass($owner)->isTrait();
		$resolved = $described === null
			? [false, [], [], null, false, [], false, [], null, true, $traited]
			: [$described[0], $described[1], $described[2], null, false, [], false, $refs, null, false, $traited];
		if (isset($described[3])) {
			$resolved[11] = true;
		}

		if (isset($described[4])) {
			$resolved[12] = true;
		}

		if (isset($described[5])) {
			$resolved[13] = $described[5];
		}

		if ($feds !== []) {
			$resolved[15] = $feds;
		}

		if ($add->getKind() === ComponentAdd::ADD) {
			$resolved[3] = $this->nameOf($add->getName(), $add->getClass());
			$resolved[4] = $add->getMember() === '__construct'
				&& $add->getOrigins() === [['this']]
				&& $add->getClass() !== null;

			return $resolved;
		}

		try {
			$targets = [];
			foreach ($this->callees($add) as [$target, $parameters]) {
				$targets[] = [
					$target,
					$parameters === null ? null : self::selected(
						$this->parameterSummary($parameters, null, $profiles),
						$add,
					),
				];
				if ($target === self::NETTE_FORM) {
					$resolved[6] = $this->nameOf($add->argumentNameAt(1, 'name'), $add->getClass());
				}
			}

			$resolved[5] = $targets;
			if ($this->decides($add)) {
				$resolved[14] = true;
			}
		} catch (NeedsEveryFile $e) {
			$resolved[5] = null;
		}

		if (self::callsConstructor($add) && $this->project) {
			$resolved[8] = $this->passesOf($add, $refs === [] ? $value : null, $profiles);
		}

		return $resolved;
	}

	/**
	 * @return list<Ref>
	 */
	private function collectedRefs(): array
	{
		return $this->refs ?? [];
	}

	// A value as the end of the run reads it, the classes named profiled; null where ClassProfiles cannot describe it.

	/**
	 * @param array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>} $value
	 * @param array<string, Profile> $profiles
	 * @return Value|null
	 */
	private function described(array $value, array &$profiles): ?array
	{
		[$types, $exact] = $value;
		$any = false;
		$atoms = [];
		foreach ($types as $type) {
			$described = ClassProfiles::ofValue($type);
			if ($described === null) {
				return null;
			}

			if ($described === true) {
				$any = true;

				continue;
			}

			foreach ($described as $atom) {
				$atoms[$atom] = true;
			}
		}

		$described = [$any, array_keys($atoms), $exact];
		foreach ([...$described[1], ...$exact] as $class) {
			$profiles[$class] ??= ClassProfiles::of($this->reflectionProvider, $class);
		}

		if (isset($value[2])) {
			$described[3] = true;
		}

		if (isset($value[3])) {
			$described[4] = true;
		}

		if (isset($value[4])) {
			$described[5] = $value[4];
		}

		return $described;
	}

	// What a constructor's call passes to the constructor it runs (constructsClass()): for each parameter it passes to
	// and each type the parameter declares, the value narrowed to it (narrowedTo()), null where the value is not known
	// here; for `new static` and a call of `__construct()` on an object, which may run the constructor of other classes,
	// only that. Null where it runs no constructor of a first-party class, whose parameters alone the facts read.

	/**
	 * @param array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}|null $value
	 * @param array<string, Profile> $profiles
	 * @return Passes|null
	 */
	private function passesOf(ComponentAdd $add, ?array $value, array &$profiles): ?array
	{
		$callee = $add->getCallee();
		if ($callee[0] === 'method') {
			return ['any'];
		}

		if (strtolower($callee[1]) === 'static') {
			return $add->getClass() === null ? null : ['static', $add->getClass()];
		}

		$class = $this->className($callee[1], $add->getClass());
		if ($class === null || !$this->reflectionProvider->hasClass($class)) {
			return null;
		}

		$constructor = $this->reflectionProvider->getClass($class)->getNativeReflection()->getConstructor();
		$file = $constructor === null ? false : $constructor->getFileName();
		if ($constructor === null || $file === false || !$this->isFirstParty($file)) {
			return null;
		}

		$declaring = $constructor->getDeclaringClass()->getName();
		$passed = [];
		foreach ($constructor->getParameters() as $position => $parameter) {
			if ($parameter->isVariadic() || !$this->passes($add, $position, $parameter->getName())) {
				continue;
			}

			foreach (self::typeOrigins($parameter->getType(), $declaring) as $origin) {
				$declared = $this->typeOfOrigin($origin, $declaring, 0);
				if ($declared !== null) {
					$passed[$position][implode("\1", $origin)] = $value === null
						? null
						: $this->described($this->narrowedTo($value, $declared), $profiles);
				}
			}
		}

		return ['=', $declaring, $passed];
	}

	// The origins AddContext::typeOrigins() reads from the declared type of a constructor's parameter.

	/**
	 * @return list<list<string>>
	 */
	private static function typeOrigins(?ReflectionType $type, string $class): array
	{
		if ($type === null) {
			return [['unknown']];
		}

		if (!$type instanceof ReflectionNamedType) {
			$origins = [];
			foreach (method_exists($type, 'getTypes') ? $type->getTypes() : [] as $inner) {
				foreach (self::typeOrigins($inner, $class) as $origin) {
					if ($origin !== ['none'] && !in_array($origin, $origins, true)) {
						$origins[] = $origin;
					}
				}
			}

			return $origins === [] ? [['none']] : $origins;
		}

		$name = strtolower($type->getName());
		if (in_array($name, AddContext::NOT_OBJECTS, true)) {
			return [['none']];
		}

		if ($name === 'self' || $name === 'static') {
			return [['type', $class]];
		}

		return $type->isBuiltin() ? [['unknown']] : [['type', $type->getName()]];
	}

	// What a first-party class using a first-party trait, itself or through an ancestor, makes of the trait's facts whose
	// resolution `$this` decides (traitUsers()): each resolved with `$this` an object of the class, unless the class's
	// parent uses the trait and makes the same of it. The end of the run joins those of every class (joinedForUsers()).

	/**
	 * @param callable(string): list<array{AddData, bool}> $factsOf
	 * @param array<string, Profile> $profiles
	 * @return array<string, array<string, Resolved>>
	 */
	public function traitResolutions(string $className, callable $factsOf, array &$profiles): array
	{
		if (!$this->project || !$this->reflectionProvider->hasClass($className)) {
			return [];
		}

		$class = $this->reflectionProvider->getClass($className);
		if (!$class->isClass()) {
			return [];
		}

		$parent = $class->getParentClass();
		$inherited = [];
		foreach ($parent === null ? [] : [$parent, ...$parent->getParents()] as $level) {
			foreach ($level->getTraits(true) as $trait) {
				$inherited[strtolower($trait->getName())] = true;
			}
		}

		$resolutions = [];
		foreach ([$class, ...$class->getParents()] as $level) {
			foreach ($level->getTraits(true) as $trait) {
				$file = $trait->getFileName();
				if ($file === null || isset($resolutions[$file]) || !$this->isFirstParty($file)) {
					continue;
				}

				$resolutions[$file] = [];
				foreach ($factsOf($file) as [$data, $widening]) {
					$add = ComponentAdd::fromArray($file, $data);
					if (
						strtolower((string) $add->getClass()) !== strtolower($trait->getName())
						|| !$this->mayGiveReason($add, $widening)
					) {
						continue;
					}

					$scratch = [];
					$own = $this->resolvedOf($add, $scratch);
					if (!$own[9] && $own[5] !== null) {
						continue;
					}

					$userProfiles = [];
					$resolved = $this->resolvedForUser($add, $class->getName(), $userProfiles);
					if (
						$parent !== null
						&& isset($inherited[strtolower($trait->getName())])
						&& $this->resolvedForUser($add, $parent->getName(), $scratch) === $resolved
					) {
						continue;
					}

					$resolutions[$file][self::factKey($add)] = $resolved;
					$profiles += $userProfiles;
				}
			}
		}

		return array_filter($resolutions, static fn (array $facts): bool => $facts !== []);
	}

	public static function factKey(ComponentAdd $add): string
	{
		return sha1(serialize($add->toArray()));
	}

	/**
	 * @param array<string, Profile> $profiles
	 * @return Resolved
	 */
	private function resolvedForUser(ComponentAdd $add, string $user, array &$profiles): array
	{
		$key = $user . "\0" . $add->getFile() . "\0" . self::factKey($add);
		if (!isset($this->userResolutions[$key])) {
			$userProfiles = [];
			$this->traitUser = $user;
			try {
				$this->userResolutions[$key] = [$this->resolvedOf($add, $userProfiles), $userProfiles];
			} finally {
				$this->traitUser = null;
			}
		}

		$profiles += $this->userResolutions[$key][1];

		return $this->userResolutions[$key][0];
	}

	// A fact of a trait whose value or callees `$this` decides, as the classes using the trait resolved it, joined: what
	// the trait's own worker could not tell is what any of them makes of it, none where nothing uses the trait.

	/**
	 * @param Resolved $resolved
	 * @return Resolved
	 */
	private function joinedForUsers(int $index, int $at, ComponentAdd $add, array $resolved): array
	{
		$key = $index . ':' . $at;
		if (isset($this->joined[$key])) {
			return $this->joined[$key];
		}

		foreach ($this->facts() as [, , , , $fileResolved]) {
			if ($fileResolved === null) {
				throw new NeedsReflection();
			}
		}

		$value = [false, [], [], [], false];
		$targets = [];
		foreach ($this->source->traitResolutionsOf($add->getFile(), self::factKey($add)) as $user) {
			$value[0] = $value[0] || $user[0];
			$value[1] = self::merged($value[1], $user[1]);
			$value[2] = self::merged($value[2], $user[2]);
			$value[3] = self::merged($value[3], $user[7]);
			$value[4] = $value[4] || $user[9];
			$targets = $targets === null || $user[5] === null ? null : self::merged($targets, $user[5]);
		}

		$joined = $resolved;
		if ($resolved[9]) {
			[$joined[0], $joined[1], $joined[2], $joined[7], $joined[9]] = $value;
		}

		if ($resolved[5] === null) {
			$joined[5] = $targets;
		}

		return $this->joined[$key] = $joined;
	}

	/**
	 * @template T
	 * @param list<T> $items
	 * @param list<T> $more
	 * @return list<T>
	 */
	private static function merged(array $items, array $more): array
	{
		foreach ($more as $item) {
			if (!in_array($item, $items, true)) {
				$items[] = $item;
			}
		}

		return $items;
	}

	// A fact no pending read can take as a reason, a read being pending only on a container: its value is no object
	// of one. A constructor's call is kept for the parameters it passes (passedTo()).

	/**
	 * @param Resolved $resolved
	 * @param array<string, Profile> $profiles
	 */
	public static function reachesNoContainer(ComponentAdd $add, array $resolved, array $profiles): bool
	{
		if (
			$resolved[0]
			|| $resolved[9]
			|| $resolved[7] !== []
			|| isset($resolved[15])
			|| ($add->getKind() === ComponentAdd::HAND && self::callsConstructor($add))
		) {
			return false;
		}

		foreach ([...$resolved[1], ...$resolved[2]] as $class) {
			if (!isset($profiles[$class]) || !ClassProfiles::noContainer($profiles[$class])) {
				return false;
			}
		}

		return true;
	}

	// What a call of a method of a class runs (methodOf()), its parameters described for a judgement without
	// reflection; an anonymous class, which the end of the run does not know, as methodOf() answers it there.

	/**
	 * @param array<string, Profile> $profiles
	 * @return MethodSummary
	 */
	public function methodSummary(string $className, string $method, array &$profiles): array
	{
		if (
			$this->reflectionProvider->hasClass($className)
			&& $this->reflectionProvider->getClass($className)->isAnonymous()
		) {
			return [[$className, null]];
		}

		$summary = [];
		foreach ($this->methodOf($className, $method) as [$target, $parameters]) {
			$summary[] = [$target, $parameters === null ? null : $this->parameterSummary($parameters, null, $profiles)];
		}

		return $summary;
	}

	// What a judgement of a pending read of a container needs of it: its profile, whether it is known, the ancestors and
	// traits outside first-party code and nette/* (collect()), and what each of its methods runs, a parameter's
	// acceptance of an object of the class decided here. Null for a class that is no container, which only
	// dumpComponentAdds() asks about and which is judged by reflection.

	/**
	 * @return PendingProfile|null
	 */
	public function pendingProfile(string $className): ?array
	{
		$className = $this->canonical($className);

		$profile = ClassProfiles::of($this->reflectionProvider, $className, true);
		if (!$this->reflectionProvider->hasClass($className)) {
			return [$profile, false, [], []];
		}

		$class = $this->reflectionProvider->getClass($className);
		if (!$class->is(IContainer::class)) {
			return null;
		}

		$ancestors = [];
		foreach (array_merge($class->getParents(), array_values($class->getTraits(true))) as $ancestor) {
			$file = $ancestor->getFileName();
			if (
				($file === null || (!$this->isFirstParty($file) && $this->packages->mayAdd($file)))
				&& strncmp($ancestor->getName(), 'Nette\\', 6) !== 0
			) {
				$ancestors[] = $ancestor->getName();
			}
		}

		$methods = [];
		$profiles = [];
		foreach ($class->getNativeReflection()->getMethods() as $method) {
			$summary = [];
			foreach ($this->methodOf($className, $method->getName()) as [$target, $parameters]) {
				$summary[] = [
					$target,
					$parameters === null ? null : $this->parameterSummary($parameters, $className, $profiles),
				];
			}

			$methods[strtolower($method->getName())] = $summary;
		}

		return [$profile, true, $ancestors, $methods];
	}

	// The methods of a first-party class only a call the analysis sees can enter (Instances): no constructor or magic
	// method, none declared by an ancestor or interface outside first-party code (which that code may call), none the
	// framework calls by its name (an action, a render, a signal, a factory, an inject method), none with an attribute,
	// none of test code, and in a library none another package may call (public, protected). With the class and its
	// ancestors, lowercase.

	/**
	 * @return array{list<string>, list<string>}|null
	 */
	public function methodEntries(string $className): ?array
	{
		$className = $this->canonical($className);

		if (!$this->reflectionProvider->hasClass($className)) {
			return null; // @codeCoverageIgnore nondeterministic: depends on how PHPStan splits the files between workers
		}

		$class = $this->reflectionProvider->getClass($className);
		$file = $class->getFileName();
		// A test's methods are called by its runner.
		if (
			$class->isAnonymous()
			|| $class->isInterface()
			|| $class->isTrait()
			|| $file === null
			|| $this->testCode->isTest($file)
		) {
			return null;
		}

		$outside = [];
		foreach ([...$class->getParents(), ...array_values($class->getInterfaces())] as $ancestor) {
			$file = $ancestor->getFileName();
			if ($file === null || !$this->isFirstParty($file)) {
				$outside[] = $ancestor->getNativeReflection();
			}
		}

		$component = $class->is(IComponent::class);
		$eligible = [];
		foreach ($class->getNativeReflection()->getMethods() as $method) {
			$name = strtolower($method->getName());
			if (
				strtolower($method->getDeclaringClass()->getName()) !== strtolower($class->getName())
				|| strncmp($name, '__', 2) === 0
				|| (!$method->isPrivate() && !$this->project)
				|| strncmp($name, 'inject', 6) === 0
				|| ($component && preg_match('~^(action|render|handle|createcomponent)~', $name) === 1)
				|| (PHP_VERSION_ID >= 80_000 && $method->getAttributes() !== [])
			) {
				continue;
			}

			foreach ($outside as $ancestor) {
				if ($ancestor->hasMethod($name)) {
					continue 2;
				}
			}

			$eligible[] = $name;
		}

		$ancestors = [strtolower($class->getName())];
		foreach ([...$class->getParentClassesNames(), ...array_keys($class->getInterfaces())] as $ancestor) {
			$ancestors[] = strtolower($ancestor);
		}

		return [$eligible, $ancestors];
	}

	// The classes a marker's receiver may be an object of and those with their ancestors, lowercase; null where it may
	// be any object.

	/**
	 * @param list<list<string>> $origins
	 * @return array{list<string>, list<string>}|null
	 */
	public function markerClasses(array $origins, ?string $owner): ?array
	{
		$classes = [];
		$ancestors = [];
		foreach ($origins as $origin) {
			try {
				$type = $this->typeOfOrigin($origin, $owner, 0);
			} catch (Throwable $e) {
				return null;
			}

			if ($type === null || self::isData($type) || $type->isObject()->no()) {
				continue;
			}

			$names = $type->getObjectClassNames();
			$named = [];
			foreach ($names as $name) {
				$named[] = new ObjectType($name);
			}

			if ($names === [] || !TypeCombinator::remove($type, TypeCombinator::union(...$named))->isObject()->no()) {
				return null;
			}

			foreach ($names as $name) {
				$classes[strtolower($name)] = true;
				$ancestors[strtolower($name)] = true;
				if ($this->reflectionProvider->hasClass($name)) {
					$reflection = $this->reflectionProvider->getClass($name);
					foreach ([...$reflection->getParentClassesNames(), ...array_keys(
						$reflection->getInterfaces(),
					)] as $ancestor) {
						$ancestors[strtolower($ancestor)] = true;
					}
				}
			}
		}

		return [array_keys($classes), array_keys($ancestors)];
	}

	// What a subclass reason needs of a first-party class that may be a subclass of a container (subclassReasons()):
	// its ancestors, the factories it has, and whether it overrides createComponent().

	/**
	 * @return SubclassProfile|null
	 */
	public function subclassProfile(string $className): ?array
	{
		$className = $this->canonical($className);

		if (!$this->reflectionProvider->hasClass($className)) {
			return null; // @codeCoverageIgnore nondeterministic: depends on how PHPStan splits the files between workers
		}

		$class = $this->reflectionProvider->getClass($className);
		if (!$class->is(IContainer::class)) {
			return null;
		}

		$native = $class->getNativeReflection();
		$factories = [];
		foreach ($native->getMethods() as $method) {
			if (strncmp(strtolower($method->getName()), 'createcomponent', 15) === 0) {
				$factories[] = $method->getName();
			}
		}

		return [
			ClassProfiles::of($this->reflectionProvider, $className)[2],
			$factories,
			$native->hasMethod('createComponent')
				&& strncmp($native->getMethod('createComponent')->getDeclaringClass()->getName(), 'Nette\\', 6) !== 0,
		];
	}

	// Each parameter's name, whether it is variadic, whether it may take an object, and the classes it may take an
	// object of (null where ClassProfiles cannot describe its type), or for a class given whether it may take an object
	// of that class.

	/**
	 * @param list<ParameterReflection> $parameters
	 * @param array<string, Profile> $profiles
	 * @return Parameters
	 */
	private function parameterSummary(array $parameters, ?string $className, array &$profiles): array
	{
		$any = new ObjectWithoutClassType();
		$summary = [];
		foreach ($parameters as $parameter) {
			$type = $parameter->getType();
			if (self::isData($type)) {
				$summary[] = [$parameter->getName(), $parameter->isVariadic(), false, $className !== null ? false : []];

				continue;
			}

			if ($className !== null) {
				$accepts = !$type->isSuperTypeOf(new ObjectType($className))->no();
			} else {
				$accepts = ClassProfiles::ofParameter($type);
				foreach (is_array($accepts) ? $accepts : [] as $class) {
					if ($class === ClassProfiles::CALLABLE) {
						continue;
					}

					$profiles[$class] ??= ClassProfiles::of($this->reflectionProvider, $class);
				}
			}

			$summary[] = [$parameter->getName(), $parameter->isVariadic(), !$type->isSuperTypeOf($any)->no(), $accepts];
		}

		return $summary;
	}

	// The parameter a fact's argument is passed to (accepts()): true where there is none, which takes anything.

	/**
	 * @param Parameters $parameters
	 * @return true|array{bool, list<string>|bool|null}
	 */
	private static function selected(array $parameters, ComponentAdd $add)
	{
		$parameter = null;
		if ($add->getPosition() >= 0) {
			$parameter = $parameters[$add->getPosition()] ?? null;
			if ($parameter === null && $parameters !== [] && $parameters[count($parameters) - 1][1]) {
				$parameter = $parameters[count($parameters) - 1];
			}
		} elseif ($add->getPosition() === ComponentAdd::NAMED) {
			foreach ($parameters as $candidate) {
				if ($candidate[0] === $add->getArgumentName()) {
					$parameter = $candidate;
				}
			}
		}

		return $parameter === null ? true : [$parameter[2], $parameter[3]];
	}

	/**
	 * @param list<string> $instanceClasses
	 * @return list<string>
	 */
	public function reasons(string $className, string $name, array $instanceClasses = [], bool $created = false): array
	{
		$className = $this->canonical($className);

		if ($instanceClasses === []) {
			return $this->answer($className, $name, null)[0];
		}

		$at = (int) strrpos($name, '-');
		$instance = [$className, substr($name, 0, $at)];
		$reasons = [];
		foreach ($instanceClasses as $instanceClass) {
			foreach ($this->answer($instanceClass, substr($name, $at + 1), $instance, $created)[0] as $reason) {
				if (!in_array($reason, $reasons, true)) {
					$reasons[] = $reason;
				}
			}
		}

		return $reasons;
	}

	public static function key(string $className, string $name): string
	{
		return $className . '::' . $name;
	}

	/**
	 * @return list<array{string, ComponentAdd|null}>
	 */
	public function allReasons(string $className, string $name): array
	{
		$className = $this->canonical($className);

		return $this->collect($className, $name, null, null);
	}

	/**
	 * @param array{string, string}|null $instance
	 * @return array{list<string>, string}
	 */
	private function answer(string $className, string $name, ?array $instance, bool $created = false): array
	{
		$key = self::key($className, $name) . ($instance === null ? '' : "\0" . $instance[0] . "\0" . $instance[1])
			. ($created ? "\0created" : '');
		if (isset($this->answers[$key])) {
			return $this->answers[$key];
		}

		$reasons = [];
		if ($instance === null) {
			foreach ($this->collect($className, $name, self::MAX_REASONS + 1, null) as [$reason]) {
				$reasons[] = $reason;
			}
		} else {
			// Every reason of the class once, then those of the facts that may act on the instance.
			$all = $this->every[self::key($className, $name) . ($created ? "\0created" : '')] ??= $this->collect(
				$className,
				$name,
				null,
				null,
				$created,
			);
			foreach ($all as [$reason, $add]) {
				if (
					!in_array($reason, $reasons, true)
					&& ($add === null || !$this->actsElsewhere($add, $instance))
				) {
					$reasons[] = $reason;
					if (count($reasons) > self::MAX_REASONS) {
						break;
					}
				}
			}
		}

		if ($reasons === ['the class is not known']) {
			return $this->answers[$key] = [$reasons, 'missing'];
		}

		$shown = count($reasons) > self::MAX_REASONS
			? [...array_slice($reasons, 0, self::MAX_REASONS), 'others']
			: $reasons;

		return $this->answers[$key] = [$shown, sha1(serialize($shown))];
	}

	// Whether the method holding a fact may run (Instances::happens()).
	private function runs(ComponentAdd $add): bool
	{
		return $this->instances()->happens($add);
	}

	private function instances(): Instances
	{
		return $this->instances ??= $this->source->instances();
	}

	// Whether a fact gives no reason for the object asked about: its method never runs (Instances::happens()), or, for
	// the child at a path of an object of a root class, every object it may act on is another one.

	/**
	 * @param array{string, string}|null $instance
	 */
	private function actsElsewhere(ComponentAdd $add, ?array $instance): bool
	{
		if (!$this->runs($add)) {
			return true;
		}

		if (!$this->instances()->isComplete()) {
			return false;
		}

		if ($instance === null) {
			return false;
		}

		if (!isset($this->rootAncestors[$instance[0]])) {
			$pending = $this->source->pendingProfile($instance[0]);
			if ($pending === null) {
				$this->reflecting();
			}

			$profile = $pending === null
				? ClassProfiles::of(
					$this->reflectionProvider,
					$instance[0],
					true,
				)
				: $pending[0];
			$this->rootAncestors[$instance[0]] = [strtolower($instance[0]), ...$profile[2]];
		}

		return $this->instances()->elsewhere($add, $instance[1], $this->rootAncestors[$instance[0]]);
	}

	// Every reason with the site it was found at, a reason text once unless a limit is given; the facts are read until
	// the limit of distinct reasons is reached.

	/**
	 * @param array{string, string}|null $instance
	 * @return list<array{string, ComponentAdd|null}>
	 */
	private function collect(
		string $className,
		string $name,
		?int $limit,
		?array $instance,
		bool $created = false
	): array
	{
		if ($this->questions !== null) {
			$this->questions->computing('adds collect');
		}

		$pending = $this->local ? null : $this->source->pendingProfile($className);
		if ($pending !== null) {
			return $this->collectResolved($className, $pending, $name, $limit, $instance, $created);
		}

		$this->reflecting();

		if (!$this->reflectionProvider->hasClass($className)) {
			return [['the class is not known', null]];
		}

		$class = $this->reflectionProvider->getClass($className);
		$object = new ObjectType($className);
		$reasons = [];
		$found = [];
		foreach (array_merge($class->getParents(), array_values($class->getTraits(true))) as $ancestor) {
			$file = $ancestor->getFileName();
			if (
				($file === null || (!$this->isFirstParty($file) && $this->packages->mayAdd($file)))
				&& strncmp($ancestor->getName(), 'Nette\\', 6) !== 0
			) {
				$reasons[] = sprintf('it extends %s, which the analysis does not read', $ancestor->getName());
				$found[] = [$reasons[count($reasons) - 1], null];
			}
		}

		$strict = $this->strict($className);
		foreach ($created || $strict ? [] : $this->subclassReasons($class, $name) as $reason) {
			$reasons[] = $reason;
			$found[] = [$reason, null];
		}

		$any = new ObjectWithoutClassType();
		foreach ($this->facts() as $index => [$file]) {
			if ($limit !== null && count($reasons) >= $limit) {
				break;
			}

			foreach ($this->records($index) as $at => $record) {
				if ($limit !== null && count($reasons) >= $limit) {
					break 2;
				}

				if (is_string($record)) {
					$literal = self::literal($name);
					if (strncmp($record, $literal, strlen($literal)) !== 0) {
						continue;
					}

					foreach (ComponentAddIndex::decode(substr($record, strlen($literal))) as $data) {
						$record = [ComponentAdd::fromArray($file, $data), null];
						$this->facts[$index][2][$at] = $record;
					}

					if (is_string($record)) {
						continue;
					}
				}

				[$add, $value] = $record;
				if ($this->actsElsewhere($add, $instance) || ($strict && $this->childOwn($add, $className))) {
					continue;
				}

				$reason = $add->getKind() === ComponentAdd::ADD
					? $this->addReason($index, $at, $add, $value, $class, $object, $name, $any)
					: $this->handReason($index, $at, $add, $value, $object, $name, $any);
				if ($reason === null) {
					continue;
				}

				if (!in_array($reason, $reasons, true)) {
					$reasons[] = $reason;
				} elseif ($limit !== null) {
					continue;
				}

				$found[] = [$reason, $add];
			}
		}

		return $found;
	}

	// collect() over what the workers resolved: the class's profile from the worker of a pending read, the subclasses'
	// from the workers of their files, and of the facts only those whose value may be an object of the class, by the
	// classes they name (atomIndex()); a fact or a file no worker resolved is judged by reflection, the class reflected
	// then.

	/**
	 * @param PendingProfile $pending
	 * @param array{string, string}|null $instance
	 * @return list<array{string, ComponentAdd|null}>
	 */
	private function collectResolved(
		string $className,
		array $pending,
		string $name,
		?int $limit,
		?array $instance,
		bool $created
	): array
	{
		[$profile, $known, $ancestors] = $pending;
		if (!$known || $profile[0] === null) {
			return [['the class is not known', null]];
		}

		$reasons = [];
		$found = [];
		foreach ($ancestors as $ancestor) {
			$reasons[] = sprintf('it extends %s, which the analysis does not read', $ancestor);
			$found[] = [$reasons[count($reasons) - 1], null];
		}

		$factory = ContainerLazyRead::factoryMethodFor($name);
		$this->candidates ??= $this->withoutDead($this->source->subclassCandidates());
		$class = null;
		$strict = !$this->project && strpos($profile[1], 'a') === false && strpos($profile[1], 'i') === false;
		$ancestorsOf = [];
		foreach ($strict ? $this->candidates : [] as [$subclassName, $subclass]) {
			if ($subclass !== null) {
				$ancestorsOf[$subclassName] = $subclass[0];
			}
		}

		foreach ($created || $strict ? [] : $this->candidates as [$subclassName, $subclass]) {
			if ($subclass === null) {
				$this->reflecting();
				$class ??= $this->reflected($className);
				$subclassReasons = $this->subclassReasonsOf($class, $subclassName, $factory);
			} elseif ($subclassName === $profile[0] || !in_array(strtolower($profile[0]), $subclass[0], true)) {
				$subclassReasons = [];
			} else {
				$subclassReasons = [];
				if ($factory !== null && in_array($factory, $subclass[1], true)) {
					$subclassReasons[] = sprintf('the subclass %s declares %s()', $subclassName, $factory);
				}

				if ($subclass[2]) {
					$subclassReasons[] = sprintf('the subclass %s overrides createComponent()', $subclassName);
				}
			}

			foreach ($subclassReasons as $reason) {
				$reasons[] = $reason;
				$found[] = [$reason, null];
			}
		}

		$object = new ObjectType($className);
		$any = new ObjectWithoutClassType();
		foreach ($this->candidatesOf($className, $profile) as [$index, $at]) {
			if ($limit !== null && count($reasons) >= $limit) {
				break;
			}

			$record = $this->records($index)[$at] ?? null;
			if ($record === null) {
				continue;
			}

			if (is_string($record)) {
				$literal = self::literal($name);
				if (strncmp($record, $literal, strlen($literal)) !== 0) {
					continue;
				}

				foreach (ComponentAddIndex::decode(substr($record, strlen($literal))) as $data) {
					$record = [ComponentAdd::fromArray($this->facts[$index][0], $data), null];
					$this->facts[$index][2][$at] = $record;
				}

				if (is_string($record)) {
					continue;
				}
			}

			$add = $record[0];
			if (
				$this->actsElsewhere($add, $instance)
				|| (
					$strict
					&& $this->resolvedChildOwn($add, $className, $ancestorsOf)
				)
			) {
				continue;
			}

			$reason = $this->resolvedReason($index, $at, $record, $className, $pending, $name);
			if ($reason === false) {
				$this->reflecting();
				$class ??= $this->reflected($className);
				$reason = $add->getKind() === ComponentAdd::ADD
					? $this->addReason($index, $at, $add, $record[1], $class, $object, $name, $any)
					: $this->handReason($index, $at, $add, $record[1], $object, $name, $any);
			}

			if ($reason === null) {
				continue;
			}

			if (!in_array($reason, $reasons, true)) {
				$reasons[] = $reason;
			} elseif ($limit !== null) {
				continue;
			}

			$found[] = [$reason, $add];
		}

		return $found;
	}

	// The reason a fact its worker resolved gives, false where it is judged by reflection.

	/**
	 * @param array{ComponentAdd, array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}|null, 2?: Resolved} $record
	 * @param PendingProfile $pending
	 * @return string|false|null
	 */
	private function resolvedReason(int $index, int $at, array $record, string $className, array $pending, string $name)
	{
		if (!isset($record[2])) {
			return false;
		}

		[$add, , $resolved] = $record;
		try {
			if ($resolved[10] && ($resolved[9] || $resolved[5] === null)) {
				$resolved = $this->joinedForUsers($index, $at, $add, $resolved);
			}

			$reason = $add->getKind() === ComponentAdd::ADD
				? $this->resolvedAddReason($index, $at, $add, $resolved, $className, $pending[0], $name)
				: $this->resolvedHandReason($index, $at, $add, $resolved, $className, $pending[0], $pending[3], $name);
		} catch (NeedsReflection $e) {
			return false;
		}

		$this->statistics->resolved++;

		return $reason;
	}

	// A class reflected for a judgement at the end of the run, the judgement told first (withFacts()); null where it is
	// not known.
	public function reflectedClass(string $className): ?ClassReflection
	{
		$this->reflecting();

		return $this->reflectionProvider->hasClass($className) ? $this->reflected($className) : null;
	}

	private function reflecting(): void
	{
		$this->statistics->fellBack++;
		if ($this->beforeReflection !== null) {
			($this->beforeReflection)();
			$this->beforeReflection = null;
		}
	}

	private function reflected(string $className): ClassReflection
	{
		$this->statistics->reflected++;

		return $this->reflectionProvider->getClass($className);
	}

	// The facts a judgement of a class reads, in their order: every fact no worker resolved, every fact whose value may
	// be any object, and those naming a class that may be related to the class.

	/**
	 * @param Profile $profile
	 * @return list<array{int, int}>
	 */
	private function candidatesOf(string $className, array $profile): array
	{
		$this->facts();
		if ($this->atomIndex === null) {
			$byAtom = [];
			$always = [];
			foreach ($this->facts as $index => [, , , , $fileResolved]) {
				if ($fileResolved === null) {
					foreach ($this->records($index) as $at => $record) {
						$always[] = [$index, $at];
					}

					continue;
				}

				foreach ($fileResolved as $at => $resolved) {
					if (isset($resolved[15])) {
						$always[] = [$index, $at];

						continue;
					}

					$atoms = $resolved === null ? null : $this->siteAtoms($index, $at);
					if (
						$atoms === null
						&& $resolved !== null
						&& !$resolved[0]
						&& !$resolved[9]
						&& $resolved[7] === []
					) {
						$atoms = [...$resolved[1], ...$resolved[2]];
					}

					if ($atoms === null) {
						$always[] = [$index, $at];

						continue;
					}

					foreach ($atoms as $atom) {
						$byAtom[$atom][] = [$index, $at];
					}
				}
			}

			$this->atomIndex = [$byAtom, $always];
		}

		[$byAtom, $always] = $this->atomIndex;
		$candidates = [];
		foreach ($always as $candidate) {
			$candidates[$candidate[0] . ':' . $candidate[1]] = $candidate;
		}

		foreach ($byAtom as $atom => $atomFacts) {
			$atomProfile = $this->source->profile($atom);
			if ($atomProfile !== null && !ClassProfiles::related($atom, $atomProfile, $className, $profile)) {
				continue;
			}

			foreach ($atomFacts as $candidate) {
				$candidates[$candidate[0] . ':' . $candidate[1]] = $candidate;
			}
		}

		$candidates = array_values($candidates);
		usort($candidates, static fn (array $a, array $b): int => $a <=> $b);

		return $candidates;
	}

	// The classes the typed sites of a fact allow it for, a site allowing a class only where the type of its receiver
	// (an add's `r`) or of its handed value (a hand's `a`) may be an object of the class; null where a site is not typed
	// so.

	/**
	 * @return list<string>|null
	 */
	private function siteAtoms(int $index, int $at): ?array
	{
		$sites = $this->sitesAt($index, $at);
		if ($sites === null || $sites === []) {
			return null;
		}

		$atoms = [];
		foreach ($sites as $site) {
			$typed = null;
			foreach ($site as $key) {
				if ($key[0] === 'r' || $key[0] === 'a') {
					$typed = $this->source->typeAt($this->facts[$index][0], substr($key, 1));
				}
			}

			if ($typed === null || $typed[0] === TypedAddSites::UNRELATED) {
				if ($typed === null) {
					return null;
				}

				continue;
			}

			if (!is_array($typed[0])) {
				return null;
			}

			foreach ($typed[0] as $class) {
				$atoms[] = $class;
			}
		}

		return $atoms;
	}

	/**
	 * @param Resolved $resolved
	 * @param Profile $profile
	 */
	private function resolvedAddReason(
		int $index,
		int $at,
		ComponentAdd $add,
		array $resolved,
		string $className,
		array $profile,
		string $name
	): ?string
	{
		$added = $resolved[3];
		$owner = $add->getClass();
		if (
			($added !== null && $added !== $name)
			|| (
				self::addsToForm($add)
				&& $profile[0] !== self::FORMS_CONTAINER
				&& !in_array(strtolower(self::FORMS_CONTAINER), $profile[2], true)
			)
			|| (
				$resolved[4]
				&& $owner !== null
				&& ($owner === $profile[0] || in_array(strtolower($owner), $profile[2], true))
			)
		) {
			return null;
		}

		$given = '';
		if (
			!$this->resolvedSitesAdd($index, $at, $add, $className, $profile, false)
			|| !$this->resolvedMayBe($resolved, $className, $profile)
		) {
			$given = isset($resolved[15]) && $this->resolvedSitesAdd($index, $at, $add, $className, $profile, true)
				? $this->resolvedFedGiven($resolved[15], $className, $profile)
				: null;
			if ($given === null) {
				return null;
			}
		}

		return ($added === null
			? sprintf('%s adds a child under a name that is not a literal', $this->who($add))
			: sprintf('%s adds it', $this->who($add))) . $given;
	}

	/**
	 * @param Resolved $resolved
	 * @param Profile $profile
	 * @param array<string, MethodSummary> $methods
	 */
	private function resolvedHandReason(
		int $index,
		int $at,
		ComponentAdd $add,
		array $resolved,
		string $className,
		array $profile,
		array $methods,
		string $name
	): ?string
	{
		$callees = $resolved[5];
		$known = !$resolved[9] && $resolved[7] === [];
		if (
			!self::callsConstructor($add)
			&& ($this->callsOwnMethod($add) || (self::callsOnThis($add) && $callees === []))
		) {
			return null;
		}

		$given = '';
		if ($known && !$this->resolvedMayBe($resolved, $className, $profile)) {
			$given = isset($resolved[15]) ? $this->resolvedFedGiven($resolved[15], $className, $profile) : null;
			if ($given === null) {
				return null;
			}
		}

		if ($callees === null) {
			throw new NeedsReflection();
		}

		$lists = $this->resolvedCallees(
			$index,
			$at,
			$add,
			$callees,
			isset($resolved[14]),
			$className,
			$profile,
			$given !== '',
		);
		foreach ($lists as $targets) {
			$reason = $this->resolvedHandedTo($add, $resolved, $targets, $name, $className, $profile, $methods);
			if ($reason === null) {
				continue;
			}

			if ($known || $this->resolvedMayBe($resolved, $className, $profile)) {
				return $reason . $given;
			}

			$given = isset($resolved[15]) ? $this->resolvedFedGiven($resolved[15], $className, $profile) : null;

			return $given === null ? null : $reason . $given;
		}

		return null;
	}

	/**
	 * @param Resolved $resolved
	 * @param Profile $profile
	 */
	private function resolvedMayBe(array $resolved, string $className, array $profile): bool
	{
		if ($resolved[9]) {
			throw new NeedsReflection();
		}

		if (
			$this->valueMayBe(
				self::markedValue($resolved),
				$className,
				$profile,
			)
		) {
			return true;
		}

		foreach ($resolved[7] as $ref) {
			foreach ($this->passedValues($ref) as $value) {
				if ($this->valueMayBe($value, $className, $profile)) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @param Resolved $resolved
	 * @return Value
	 */
	private static function markedValue(array $resolved): array
	{
		$value = [$resolved[0], $resolved[1], $resolved[2]];
		if (isset($resolved[11])) {
			$value[3] = true;
		}

		if (isset($resolved[12])) {
			$value[4] = true;
		}

		if (isset($resolved[13])) {
			$value[5] = $resolved[13];
		}

		return $value;
	}

	/**
	 * @param Value $value
	 * @param Profile $profile
	 */
	private function valueMayBe(array $value, string $className, array $profile): bool
	{
		if (
			isset($value[3])
			&& (self::isPresenter($profile) || (isset($value[4]) && self::isApplicationComponent($profile)))
			&& !$this->hopsBroken($value[5] ?? [])
		) {
			return false;
		}

		if ($value[0]) {
			return true;
		}

		foreach ($value[1] as $atom) {
			if (ClassProfiles::related($atom, $this->profileOf($atom), $className, $profile)) {
				return true;
			}
		}

		foreach ($value[2] as $exact) {
			if (ClassProfiles::isA($exact, $this->profileOf($exact), $className, $profile)) {
				return true;
			}
		}

		return false;
	}

	// passedTo() over what the workers resolved: the values the constructor's calls pass to the parameter, each narrowed
	// by its worker to the type the parameter declares. A call that may run the constructor without its worker knowing
	// it, a value its worker could not narrow and a file no worker analysed are judged by reflection.

	/**
	 * @param Ref $ref
	 * @return list<Value>
	 */
	private function passedValues(array $ref): array
	{
		[$className, $position, $parameter, $key, $parents] = $ref;
		$memo = strtolower($className) . "\0" . $position . "\0" . $key;
		if (isset($this->passedValues[$memo])) {
			return $this->passedValues[$memo];
		}

		$values = [];
		foreach ($this->facts() as $index => [, , , , $fileResolved]) {
			if ($fileResolved === null) {
				throw new NeedsReflection();
			}

			foreach ($this->records($index) as $record) {
				if (
					!is_array($record)
					|| $record[0]->getKind() !== ComponentAdd::HAND
					|| !self::callsConstructor($record[0])
					|| !$this->runs($record[0])
				) {
					continue;
				}

				if (!isset($record[2])) {
					throw new NeedsReflection();
				}

				$passes = $record[2][8];
				if ($passes === null) {
					continue;
				}

				if ($passes[0] === '=') {
					if (strtolower($passes[1]) !== strtolower($className) || !isset($passes[2][$position])) {
						continue;
					}

					$value = $passes[2][$position][$key] ?? null;
					if ($value === null) {
						throw new NeedsReflection();
					}

					$values[] = $value;

					continue;
				}

				if (
					$this->passes($record[0], $position, $parameter)
					&& (
						$passes[0] === 'any'
						|| strtolower($passes[1]) === strtolower($className)
						|| in_array(strtolower($passes[1]), $parents, true)
					)
				) {
					throw new NeedsReflection();
				}
			}
		}

		return $this->passedValues[$memo] = $values;
	}

	/**
	 * @return Profile
	 */
	private function profileOf(string $className): array
	{
		$profile = $this->source->profile($className);
		if ($profile === null) {
			throw new NeedsReflection();
		}

		return $profile;
	}

	// Whether the classes PHPStan types a call's receiver as decide what the call runs: where the syntax cannot type the
	// receiver, or types it as a class not declaring the method (`IComponent::setItems()` of a select box), so the call
	// gives a reason whatever runs; the types can only remove it.

	/**
	 * @param list<array{string, mixed}> $callees
	 */
	public static function typedReceiverDecides(array $callees): bool
	{
		if (in_array($callees, [[[self::UNTYPED_RECEIVER, null]], [[self::OBJECT_RECEIVER, null]]], true)) {
			return true;
		}

		foreach ($callees as [$target, $parameters]) {
			if ($parameters === null && $target !== self::NETTE_FORM && $target !== self::UNTYPED_RECEIVER) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param list<string>|string|null $type
	 * @param Profile $profile
	 */
	private function resolvedTypedMayBe($type, string $className, array $profile): bool
	{
		if ($type === TypedAddSites::UNRELATED) {
			return false;
		}

		if (!is_array($type)) {
			return true;
		}

		foreach ($type as $class) {
			if (ClassProfiles::related($class, $this->profileOf($class), $className, $profile)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param Profile $profile
	 */
	private function resolvedSitesAdd(
		int $index,
		int $at,
		ComponentAdd $add,
		string $className,
		array $profile,
		bool $fed
	): bool
	{
		$sites = $this->sitesAt($index, $at);
		if ($sites === null || $sites === []) {
			return true;
		}

		foreach ($sites as $site) {
			$allowed = true;
			foreach ($site as $key) {
				$type = $this->source->typeAt($add->getFile(), substr($key, 1));
				if (
					$type !== null
					&& (
						(
							$key[0] === 'r'
							&& !($fed && $type[0] === TypedAddSites::UNRELATED)
							&& !$this->resolvedTypedMayBe($type[0], $className, $profile)
						)
						|| ($key[0] === 'v' && !$type[1])
					)
				) {
					$allowed = false;

					break;
				}
			}

			if ($allowed) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param list<array{string, Accepts}> $callees
	 * @param Profile $profile
	 * @return list<list<array{string, Accepts}>>
	 */
	private function resolvedCallees(
		int $index,
		int $at,
		ComponentAdd $add,
		array $callees,
		bool $implemented,
		string $className,
		array $profile,
		bool $fed
	): array
	{
		$sites = $this->sitesAt($index, $at);
		if ($sites === null || $sites === []) {
			return [$callees];
		}

		$untyped = $add->getCallee()[0] === 'method' && ($implemented || self::typedReceiverDecides($callees));
		$lists = [];
		foreach ($sites as $site) {
			$targets = $callees;
			foreach ($site as $key) {
				$type = $this->source->typeAt($add->getFile(), substr($key, 1));
				if ($type === null || $type[0] === TypedAddSites::OBJECT) {
					continue;
				}

				if (
					$key[0] === 'a'
					&& !($fed && $type[0] === TypedAddSites::UNRELATED)
					&& !$this->resolvedTypedMayBe($type[0], $className, $profile)
				) {
					continue 2;
				}

				if (($key[0] === 'c' || $key[0] === 's') && $type[0] === TypedAddSites::UNRELATED) {
					$targets = [];
				} elseif (($key[0] === 'c' || $key[0] === 's') && $type[0] === TypedAddSites::COMPONENT_MIXED) {
					$targets = [[self::UNTYPED_RECEIVER, null]];
				} elseif (($key[0] === 'c' || $key[0] === 's') && $untyped && is_array($type[0])) {
					$targets = [];
					foreach ($type[0] as $class) {
						$summary = $this->source->methodSummary($class, $add->getCallee()[1]);
						if ($summary === null) {
							throw new NeedsReflection();
						}

						foreach ($summary as [$target, $parameters]) {
							$targets[] = [$target, $parameters === null ? null : self::selected($parameters, $add)];
						}
					}
				}
			}

			if (!in_array($targets, $lists, true)) {
				$lists[] = $targets;
			}
		}

		return $lists;
	}

	/**
	 * @param Resolved $resolved
	 * @param list<array{string, true|array{bool, list<string>|bool|null}|null}> $targets
	 * @param Profile $profile
	 * @param array<string, MethodSummary> $methods
	 */
	private function resolvedHandedTo(
		ComponentAdd $add,
		array $resolved,
		array $targets,
		string $name,
		string $className,
		array $profile,
		array $methods
	): ?string
	{
		foreach ($targets as [$target, $accepts]) {
			if ($target === self::UNTYPED_RECEIVER) {
				$own = $methods[strtolower($add->getCallee()[1])] ?? $methods['__call'] ?? null;
				if ($own === null) {
					continue;
				}

				$ownTargets = [];
				foreach ($own as [$ownTarget, $parameters]) {
					$ownTargets[] = [$ownTarget, $parameters === null ? null : self::selected($parameters, $add)];
				}

				$reason = $this->resolvedHandedTo($add, $resolved, $ownTargets, $name, $className, $profile, $methods);
				if ($reason !== null) {
					return $reason;
				}

				continue;
			}

			if ($target === self::NETTE_FORM) {
				if ($add->getPosition() !== 0 && $add->getArgumentName() !== 'parent') {
					continue;
				}

				if ($resolved[6] === false) {
					throw new NeedsReflection();
				}

				if ($resolved[6] === null || $resolved[6] === $name) {
					return sprintf('%s creates a form adding itself to it', $this->who($add));
				}

				continue;
			}

			if (is_array($accepts) && (!$accepts[0] || !$this->acceptsClass($accepts[1], $className, $profile))) {
				continue;
			}

			return sprintf('%s hands it to %s, which the analysis does not read', $this->who($add), $target);
		}

		return null;
	}

	/**
	 * @param list<string>|bool|null $accepts
	 * @param Profile $profile
	 */
	private function acceptsClass($accepts, string $className, array $profile): bool
	{
		if ($accepts === null) {
			throw new NeedsReflection();
		}

		if (is_bool($accepts)) {
			return $accepts;
		}

		foreach ($accepts as $class) {
			if (
				$class === ClassProfiles::CALLABLE
					? ClassProfiles::callable($profile)
					: ClassProfiles::related($class, $this->profileOf($class), $className, $profile)
			) {
				return true;
			}
		}

		return false;
	}

	// The facts of each file in the order of its path, a file decoded when a judgement first reaches it; a fact that
	// can be no reason for any object is dropped once that is known, and an add under a literal name is kept as that
	// name and its data until a judgement asks for the name.

	/**
	 * @return array<int, FileFacts>
	 */
	private function facts(): array
	{
		if (!$this->read) {
			$this->read = true;
			$this->hierarchy();
			foreach ($this->source->encodedFacts() as $file => $encoded) {
				// A test file's worker sends none where tests do not count; a file no worker analysed is skipped here.
				if ($this->testCode->isExcluded($file)) {
					continue;
				}

				$this->facts[] = [$file, $encoded, [], $this->source->sitesOf($file), $this->source->resolvedOf($file)];
			}

			$this->source->release();
		}

		return $this->facts;
	}

	/**
	 * @return array<int, array{0: ComponentAdd, 1: array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}|null, 2?: Resolved}|string>
	 */
	private function records(int $index): array
	{
		[$file, $encoded, , $sites, $resolved] = $this->facts[$index];
		if ($encoded !== null) {
			$records = [];
			foreach (ComponentAddIndex::decode($encoded) as $at => $data) {
				if ($resolved !== null) {
					$records[] = isset($resolved[$at])
						? [ComponentAdd::fromArray($file, $data), null, $resolved[$at]]
						: [ComponentAdd::fromArray($file, $data), null];

					continue;
				}

				if ($data[0] === ComponentAdd::ADD && ($data[4][0] ?? null) === 'lit') {
					$records[] = self::literal($data[4][1]) . ComponentAddIndex::encode([$data]);

					continue;
				}

				$add = ComponentAdd::fromArray($file, $data);
				$records[] = [$add, null];
				if (
					$data[0] === ComponentAdd::HAND
					&& in_array($data[5][0] ?? '', ['method', 'static', 'func'], true)
				) {
					$this->hands[$index][] = $add;
				}
			}

			$this->facts[$index] = [$file, null, $records, $sites, $resolved];
		}

		return $this->facts[$index][2];
	}

	private static function literal(string $name): string
	{
		return pack('N', strlen($name)) . $name;
	}

	// The value a fact resolving the name rests on (Finality::aliasDependency()); null without the index.

	/**
	 * @return array{string, string}|null
	 */
	public function aliasDependency(string $className): ?array
	{
		return $this->finality === null ? null : $this->finality->aliasDependency($className);
	}

	// The declarations of the file that may run, as the class hierarchy index reads it (Finality::declaredIn()): one under
	// `if (false)` or after a top-level `return` declares no class. All of them where the index did not read the file.

	/**
	 * @param list<Declaration> $declarations
	 * @return list<Declaration>
	 */
	public function running(string $file, array $declarations): array
	{
		$declared = $this->finality === null ? null : $this->finality->declaredIn($file);
		if ($declared === null) {
			return $declarations;
		}

		$running = [];
		foreach ($declarations as $declaration) {
			if (in_array(strtolower($declaration[1]), $declared, true)) {
				$running[] = $declaration;
			}
		}

		return $running;
	}

	// The class a name stands for: an alias of the scanned code is its original (Finality::canonicalName()).
	private function canonical(string $className): string
	{
		return $this->finality === null ? $className : $this->finality->canonicalName($className);
	}

	private function hierarchy(): DeclaredHierarchy
	{
		if ($this->local) {
			throw new NeedsEveryFile();
		}

		if ($this->hierarchy === null) {
			$this->hierarchy = new DeclaredHierarchy(
				$this->reflectionProvider,
				$this->runningDeclarations()[0],
				fn (string $class): string => $this->canonical($class),
			);
		}

		return $this->hierarchy;
	}

	// The declarations that count, and the names only declarations that do not count declare: no class, so neither a
	// subclass candidate nor one PHPStan's reflection of such a declaration may stand for. A declaration that cannot run
	// never counts; one in test code (a hand-written double) only where the class hierarchy counts the test doubles, as
	// ChildExistence::openness() reads them.

	/**
	 * @return array{list<Declaration>, array<string, true>}
	 */
	private function runningDeclarations(): array
	{
		if ($this->running !== null) {
			return $this->running;
		}

		$declarations = [];
		$declared = [];
		$dead = [];
		$tests = $this->finality === null || $this->finality->countsTestDoubles();
		foreach ($this->source->declarationsByFile() as $file => $fileDeclarations) {
			$running = $tests || !$this->testCode->isTest($file) ? $this->running($file, $fileDeclarations) : [];
			foreach ($running as $declaration) {
				$declarations[] = $declaration;
				$declared[strtolower($declaration[1])] = true;
			}

			if (count($running) === count($fileDeclarations)) {
				continue;
			}

			foreach ($fileDeclarations as $declaration) {
				$dead[strtolower($declaration[1])] = true;
			}
		}

		return $this->running = [$declarations, array_diff_key($dead, $declared)];
	}

	/**
	 * @template T
	 * @param list<array{string, T}> $named
	 * @return list<array{string, T}>
	 */
	private function withoutDead(array $named): array
	{
		$dead = $this->runningDeclarations()[1];
		if ($dead === []) {
			return $named;
		}

		$kept = [];
		foreach ($named as $entry) {
			if (!isset($dead[strtolower($entry[0])])) {
				$kept[] = $entry;
			}
		}

		return $kept;
	}

	// In an open project a concrete class is read strictly: only what it or its parents define holds a child, never what
	// a subclass alone does (its factory, an add in its own body; design-rulings.md, 2026-12-08). An abstract class or an
	// interface keeps them, a subclass declaring the factory being a reason there anyway.
	private function strict(string $className): bool
	{
		if ($this->project || !$this->reflectionProvider->hasClass($className)) {
			return false;
		}

		$class = $this->reflectionProvider->getClass($className);

		return !$class->isAbstract() && !$class->isInterface();
	}

	// An add a subclass's own body makes to its own object (`$this->addComponent()` in a strict subclass).
	private function childOwn(ComponentAdd $add, string $className): bool
	{
		$owner = $add->getClass();

		return $add->getOrigins() === [['this']]
			&& $owner !== null
			&& $owner !== $className
			&& $this->reflectionProvider->hasClass($owner)
			&& $this->reflectionProvider->getClass($owner)->isSubclassOfClass(
				$this->reflectionProvider->getClass($className),
			);
	}

	// childOwn() from the ancestors the workers resolved of the first-party classes, by reflection where none did.

	/**
	 * @param array<string, list<string>> $ancestorsOf
	 */
	private function resolvedChildOwn(ComponentAdd $add, string $className, array $ancestorsOf): bool
	{
		$owner = $add->getClass();
		if ($add->getOrigins() !== [['this']] || $owner === null || $owner === $className) {
			return false;
		}

		if (isset($ancestorsOf[$owner])) {
			return in_array(strtolower($className), $ancestorsOf[$owner], true);
		}

		$this->reflecting();

		return $this->childOwn($add, $className);
	}

	/**
	 * @return list<string>
	 */
	private function subclassReasons(ClassReflection $class, string $name): array
	{
		$factory = ContainerLazyRead::factoryMethodFor($name);
		$reasons = [];
		foreach ($this->hierarchy()->classes() as $subclassName) {
			foreach ($this->subclassReasonsOf($class, $subclassName, $factory) as $reason) {
				$reasons[] = $reason;
			}
		}

		return $reasons;
	}

	/**
	 * @return list<string>
	 */
	private function subclassReasonsOf(ClassReflection $class, string $subclassName, ?string $factory): array
	{
		if (
			$subclassName === $class->getName()
			|| !$this->hierarchy()->mayDerive($subclassName, $class)
			|| !$this->hierarchy()->mayHaveFactory($subclassName, $factory)
			|| !$this->reflectionProvider->hasClass($subclassName)
			|| !$this->reflectionProvider->getClass($subclassName)->isSubclassOfClass($class)
		) {
			return [];
		}

		$reasons = [];
		$native = $this->reflectionProvider->getClass($subclassName)->getNativeReflection();
		if (
			$factory !== null
			&& $native->hasMethod($factory)
			&& $native->getMethod($factory)->getName() === $factory
		) {
			$reasons[] = sprintf('the subclass %s declares %s()', $subclassName, $factory);
		}

		if (
			$native->hasMethod('createComponent')
			&& strncmp($native->getMethod('createComponent')->getDeclaringClass()->getName(), 'Nette\\', 6) !== 0
		) {
			$reasons[] = sprintf('the subclass %s overrides createComponent()', $subclassName);
		}

		return $reasons;
	}

	/**
	 * @param array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}|null $value
	 */
	private function addReason(
		int $index,
		int $at,
		ComponentAdd $add,
		?array $value,
		ClassReflection $class,
		ObjectType $object,
		string $name,
		Type $any
	): ?string
	{
		$added = $this->nameOf($add->getName(), $add->getClass());
		if (
			($added !== null && $added !== $name)
			|| (self::addsToForm($add) && !$class->is(self::FORMS_CONTAINER))
			|| $this->constructs($add, $class)
		) {
			return null;
		}

		$given = $this->mayBe($this->valueOf($index, $at, $add, $value, $any), $object)
			? ''
			: $this->fedGiven($add, $object);
		if ($given === null) {
			return null;
		}

		if (!$this->writesComponent($add)) {
			unset($this->facts[$index][2][$at]);

			return null;
		}

		if (!$this->typedSitesAdd($index, $at, $add, $object, $given !== '')) {
			return null;
		}

		return ($added === null
			? sprintf('%s adds a child under a name that is not a literal', $this->who($add))
			: sprintf('%s adds it', $this->who($add))) . $given;
	}

	// An `add*()` call adds only where its receiver is a form container.
	private static function addsToForm(ComponentAdd $add): bool
	{
		return ($add->getCallee()[0] ?? null) === ComponentAdd::FORMS_ADD;
	}

	// An add writing what a `new` creates writes a component only where one of the classes is one; a class the analysis
	// does not know, and `new static`, may be.
	private function writesComponent(ComponentAdd $add): bool
	{
		if ($add->getValue() === []) {
			return true;
		}

		foreach ($add->getValue() as $written) {
			$class = $this->className($written, $add->getClass());
			if (
				$class === null
				|| strtolower($written) === 'static'
				|| !$this->reflectionProvider->hasClass($class)
				|| $this->reflectionProvider->getClass($class)->isTrait()
				|| $this->reflectionProvider->getClass($class)->implementsInterface(IComponent::class)
			) {
				return true;
			}
		}

		return false;
	}

	// A hand reaching no code that may take an object there is dropped; a call on `$this`, `self` or `static` needs no
	// value typed to know, a first-party class's own method no reflection.

	/**
	 * @param array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}|null $value
	 */
	private function handReason(
		int $index,
		int $at,
		ComponentAdd $add,
		?array $value,
		ObjectType $object,
		string $name,
		Type $any
	): ?string
	{
		// A constructor's call is kept for the parameters it passes (passedTo()).
		$constructs = self::callsConstructor($add);
		if (
			!$constructs
			&& ($this->callsOwnMethod($add) || (self::callsOnThis($add) && $this->callees($add) === []))
		) {
			unset($this->facts[$index][2][$at]);

			return null;
		}

		$given = $this->mayBe($this->valueOf($index, $at, $add, $value, $any), $object)
			? ''
			: $this->fedGiven($add, $object);
		if ($given === null) {
			return null;
		}

		[$calleeLists, $complete] = $this->typedCallees($index, $at, $add, $object, $given !== '');
		$open = false;
		foreach ($calleeLists as $callees) {
			$reason = $this->handedTo($add, $callees, $name, $object, $any, $open);
			if ($reason !== null) {
				return $reason . $given;
			}
		}

		if (!$open && !$constructs && $complete) {
			unset($this->facts[$index][2][$at]);
		}

		return null;
	}

	/**
	 * @param list<array{string, list<ParameterReflection>|null}> $callees
	 */
	private function handedTo(
		ComponentAdd $add,
		array $callees,
		string $name,
		ObjectType $object,
		Type $any,
		bool &$open
	): ?string
	{
		foreach ($callees as [$target, $parameters]) {
			if ($target === self::UNTYPED_RECEIVER) {
				// A receiver of no type is the class only where the class has the method (ruling of 2026-11-24): the call
				// is one of its own method.
				$open = true;
				$method = $add->getCallee()[1];
				$native = $this->reflectionProvider->hasClass($object->getClassName())
					? $this->reflectionProvider->getClass($object->getClassName())->getNativeReflection()
					: null;
				if ($native !== null && ($native->hasMethod($method) || $native->hasMethod('__call'))) {
					$reason = $this->handedTo(
						$add,
						$this->methodOf($object->getClassName(), $native->hasMethod($method) ? $method : '__call'),
						$name,
						$object,
						$any,
						$open,
					);
					if ($reason !== null) {
						return $reason;
					}
				}

				continue;
			}

			if ($target === self::NETTE_FORM) {
				if ($add->getPosition() !== 0 && $add->getArgumentName() !== 'parent') {
					continue;
				}

				$open = true;
				$added = $this->nameOf($add->argumentNameAt(1, 'name'), $add->getClass());
				if ($added === null || $added === $name) {
					return sprintf('%s creates a form adding itself to it', $this->who($add));
				}

				continue;
			}

			if ($parameters !== null && !$this->accepts($parameters, $add, $any)) {
				continue;
			}

			$open = true;
			if ($parameters !== null && !$this->accepts($parameters, $add, $object)) {
				continue;
			}

			return sprintf('%s hands it to %s, which the analysis does not read', $this->who($add), $target);
		}

		return null;
	}

	// The sites a fact was read at, typed: a site whose type PHPStan knows counts only where it may be of the class
	// (a receiver; a handed value) and may be a component (a written value). A fact without them is judged by its
	// syntax alone.

	/**
	 * @return list<list<string>>|null
	 */
	private function sitesAt(int $index, int $at): ?array
	{
		$sites = $this->facts[$index][3] ?? null;

		return $sites === null ? null : ($sites[$at] ?? null);
	}

	private function typedSitesAdd(int $index, int $at, ComponentAdd $add, ObjectType $object, bool $fed): bool
	{
		$sites = $this->sitesAt($index, $at);
		if ($sites === null || $sites === []) {
			return true;
		}

		foreach ($sites as $site) {
			$allowed = true;
			foreach ($site as $key) {
				$type = $this->source->typeAt($add->getFile(), substr($key, 1));
				if (
					$type !== null
					&& (
						(
							$key[0] === 'r'
							&& !($fed && $type[0] === TypedAddSites::UNRELATED)
							&& !$this->typedMayBe($type[0], $object)
						)
						|| ($key[0] === 'v' && !$type[1])
					)
				) {
					$allowed = false;

					break;
				}
			}

			if ($allowed) {
				return true;
			}
		}

		return false;
	}

	// The code each typed site of a hand may reach: a site whose value PHPStan types as no object of the class hands it
	// nothing, and a call on a receiver the syntax does not type runs the methods of the classes PHPStan types it as.
	// Complete where no site was left out for the class.

	/**
	 * @return array{list<list<array{string, list<ParameterReflection>|null}>>, bool}
	 */
	private function typedCallees(int $index, int $at, ComponentAdd $add, ObjectType $object, bool $fed): array
	{
		$callees = $this->callees($add);
		$sites = $this->sitesAt($index, $at);
		if ($sites === null || $sites === []) {
			return [[$callees], true];
		}

		$untyped = $add->getCallee()[0] === 'method' && ($this->decides($add) || self::typedReceiverDecides($callees));
		$lists = [];
		$complete = true;
		foreach ($sites as $site) {
			$targets = $callees;
			foreach ($site as $key) {
				$type = $this->source->typeAt($add->getFile(), substr($key, 1));
				if ($type === null || $type[0] === TypedAddSites::OBJECT) {
					continue;
				}

				if (
					$key[0] === 'a'
					&& !($fed && $type[0] === TypedAddSites::UNRELATED)
					&& !$this->typedMayBe($type[0], $object)
				) {
					$complete = false;

					continue 2;
				}

				if (($key[0] === 'c' || $key[0] === 's') && $type[0] === TypedAddSites::UNRELATED) {
					$targets = [];
				} elseif (($key[0] === 'c' || $key[0] === 's') && $type[0] === TypedAddSites::COMPONENT_MIXED) {
					$targets = [[self::UNTYPED_RECEIVER, null]];
				} elseif (($key[0] === 'c' || $key[0] === 's') && $untyped && is_array($type[0])) {
					$targets = [];
					foreach ($type[0] as $class) {
						foreach ($this->methodOf($class, $add->getCallee()[1]) as $target) {
							$targets[] = $target;
						}
					}
				}
			}

			if (!in_array($targets, $lists, true)) {
				$lists[] = $targets;
			}
		}

		return [$lists, $complete];
	}

	/**
	 * @param list<string>|string|null $type
	 */
	private function typedMayBe($type, ObjectType $object): bool
	{
		if ($type === TypedAddSites::UNRELATED) {
			return false;
		}

		return !is_array($type) || $this->mayBeAny($type, $object);
	}

	// An untyped value may be a container only where it comes from a component (ruling of 2026-11-24): what a call or an
	// element of a component gives, or anything of a component class's own body the syntax cannot follow. A declared
	// untyped property is data unless its writes show a component (ruling of 2026-12-06, untypedPropertyMayHold()); an
	// element of it where they may write one into it.

	/**
	 * @param list<string> $origin
	 */
	private function componentContext(array $origin, ComponentAdd $add, bool $elements = false): bool
	{
		$kind = $origin[0] ?? '';
		if ($kind === 'property' || $kind === 'prop') {
			$receiver = $kind === 'property'
				? ($add->getClass() === null ? null : new ObjectType($add->getClass()))
				: $this->typeOfOrigin(array_slice($origin, 2), $add->getClass(), 0);
			$declared = $receiver === null
				? null
				: $this->propertyMayHold(
					TypeCombinator::removeNull($receiver)->getObjectClassNames(),
					$origin[1],
					$elements,
				);
			if ($declared !== null) {
				return $declared;
			}
		}

		$inner = $kind === 'call' || $kind === 'prop'
			? array_slice($origin, 2)
			: ($kind === 'dim' || $kind === 'iter' || $kind === 'dims' ? array_slice($origin, 1) : null);
		if ($inner !== null && $inner !== []) {
			$type = $this->typeOfOrigin($inner, $add->getClass(), 0);
			if ($type === null || self::isData($type)) {
				return false;
			}

			return $type instanceof MixedType
				? $this->componentContext($inner, $add, $elements || ($kind !== 'call' && $kind !== 'prop'))
				: (new ObjectType(IComponent::class))->isSuperTypeOf($type)->yes();
		}

		if ($kind === 'untyped') {
			return $this->untypedEvidence($origin[1] ?? '*', $add);
		}

		$owner = $add->getClass();

		return $owner !== null
			&& $this->reflectionProvider->hasClass($owner)
			&& $this->reflectionProvider->getClass($owner)->is(IComponent::class);
	}

	// An untyped parameter is what the callers pass: a possible container only where its body shows component evidence
	// (ruling of 2026-11-25) — it creates a component, calls a method or a function declaring a component return type (a
	// child read included), or another parameter or the return is of a component type; `$this` being a component is
	// none. What the syntax could not tell (`*`, a class it does not know, a call of a known callee declaring no return
	// type, a doc comment of a closure) counts.
	private function untypedEvidence(string $evidence, ComponentAdd $add): bool
	{
		$key = $add->getClass() . "\0" . $add->getMember() . "\0" . $evidence;
		if (isset($this->evidence[$key])) {
			return $this->evidence[$key];
		}

		$this->evidence[$key] = true;
		if ($evidence === '*') {
			return true;
		}

		foreach ($evidence === '' ? [] : explode("\x1e", $evidence) as $atom) {
			$kind = $atom[0];
			$rest = substr($atom, 1);
			if ($kind === 'n' || $kind === 't') {
				$class = $this->className($rest, $add->getClass());
				if (
					$class === null
					|| !$this->reflectionProvider->hasClass($class)
					|| $this->reflectionProvider->getClass($class)->is(IComponent::class)
				) {
					return true;
				}
			} elseif ($kind === 'd' || $kind === 'p') {
				if ($this->documentsComponent($add, $kind === 'd')) {
					return true;
				}
			} elseif ($this->callShowsComponent(explode("\x1f", $rest), $add->getClass())) {
				return true;
			}
		}

		return $this->evidence[$key] = false;
	}

	// The untyped parameters of a method or a function (not of a closure, whose callers are not known) the value of a
	// fact is where its body shows no component evidence: the parameter itself, an element of it (one level), or a value
	// read from it otherwise (deep: deeper elements, a call, a property), which the calls proved to give the parameter
	// a component, or a collection of them, make an object (ruling of 2026-12-06: "Implicit is followed … If we see the
	// call with something that is proved to be a component, it is also followed."): the parameter as the component
	// given, its element as the component's children or the collection's elements, a deep read as any object. One hop:
	// a parameter given an untyped value of its caller is not followed further. The method is the class's own and its
	// ancestors' (a call resolved to an ancestor's method runs it here unless overridden), any class's for a trait's.

	/**
	 * @return list<FedParameter>
	 */
	private function fedsOf(ComponentAdd $add): array
	{
		$key = $this->traitUser . "\2" . serialize($add->toArray());
		if (isset($this->feds[$key])) {
			return $this->feds[$key];
		}

		$feds = [];
		foreach ($add->getOrigins() as $origin) {
			foreach ($this->fedOf($origin, $add) as $fed) {
				if (!in_array($fed, $feds, true)) {
					$feds[] = $fed;
				}
			}
		}

		return $this->feds[$key] = $feds;
	}

	// The untyped parameters an origin reads, with how deep: an untyped parameter of the fact's method or function, or of
	// a method writing an untyped property the origin reads that its writes do not prove a component
	// (propertyParameters(), as the removals follow it).

	/**
	 * @param list<string> $origin
	 * @return list<FedParameter>
	 */
	private function fedOf(array $origin, ComponentAdd $add): array
	{
		$levels = 0;
		$at = 0;
		$parameters = [];
		while (true) {
			$kind = $origin[$at] ?? '';
			if (($kind === 'property' || $kind === 'prop') && $parameters === []) {
				$receiver = $kind === 'property'
					? ($add->getClass() === null ? null : new ObjectType($add->getClass()))
					: $this->typeOfOrigin(array_slice($origin, $at + 2), $add->getClass(), 0);
				$classes = $receiver === null ? [] : TypeCombinator::removeNull($receiver)->getObjectClassNames();
				foreach ($classes === [] ? [] : $this->propertyParameters($classes, $origin[$at + 1]) as $written) {
					$parameters[] = [$written[0], $written[1], $written[2], $levels];
				}
			}

			if ($kind === 'dim' || $kind === 'iter') {
				$levels++;
				$at++;
			} elseif ($kind === 'dims') {
				$levels += 2;
				$at++;
			} elseif ($kind === 'call' || $kind === 'prop') {
				$levels += 2;
				$at += 2;
			} else {
				break;
			}
		}

		if (
			($origin[$at] ?? '') === 'untyped'
			&& isset($origin[$at + 3])
			&& !$this->untypedEvidence($origin[$at + 1], $add)
		) {
			$parameters[] = [$add->getClass(), $origin[$at + 2], (int) $origin[$at + 3], $levels];
		}

		$feds = [];
		foreach ($parameters as [$class, $method, $position, $depth]) {
			if ($class === null) {
				$ancestors = [];
			} elseif (
				!$this->reflectionProvider->hasClass($class)
				|| $this->reflectionProvider->getClass($class)->isTrait()
			) {
				$ancestors = null;
			} else {
				$ancestors = ComponentRemovals::describeClass($this->reflectionProvider->getClass($class))[1];
			}

			$fed = [strtolower($method), $position, $ancestors];
			if ($depth === 1) {
				$fed[3] = true;
			} elseif ($depth > 1) {
				$fed[4] = true;
			}

			$feds[] = $fed;
		}

		return $feds;
	}

	// What the calls give the untyped parameters a fact's value is (fedsOf()), judged by reflection: the arguments the
	// workers collected, and the calls of the files no worker analysed by their syntax and declared types (a value that
	// may be a component, or an iterable whose value may be one); the words naming the first that may be an object of
	// the class, null where none may.
	private function fedGiven(ComponentAdd $add, ObjectType $object): ?string
	{
		$feds = $this->fedsOf($add);
		if ($feds === []) {
			return null;
		}

		$arguments = $this->source->arguments();
		foreach ($feds as $fed) {
			foreach ($arguments[ComponentRemovals::argumentKey($fed[0], $fed[1])] ?? [] as [$argument, $file]) {
				if (!ComponentRemovals::feeds($fed, $argument)) {
					continue;
				}

				$classes = isset($fed[4]) || $argument[3] === null ? null : $argument[3];
				foreach ($classes ?? [null] as $described) {
					if ($described === null || $this->mayBeAny([$described[0]], $object)) {
						return $this->given(($argument[5] ?? false) === true, $file);
					}
				}
			}
		}

		$component = new ObjectType(IComponent::class);
		foreach ($this->facts() as $index => [$file, , , , $fileResolved]) {
			if ($fileResolved !== null) {
				continue;
			}

			$this->records($index);
			foreach ($this->hands[$index] ?? [] as $hand) {
				foreach ($feds as $fed) {
					if (!$this->handReaches($hand, $fed) || !$this->runs($hand)) {
						continue;
					}

					if (($hand->getOrigins()[0][0] ?? '') === 'arr') {
						if (!isset($fed[3]) && !isset($fed[4])) {
							continue;
						}

						$data = $hand->toArray();
						$data[3] = [];
						foreach ($hand->getOrigins() as $origin) {
							$data[3][] = array_slice($origin, 1);
						}

						[$items, $exact] = $this->typeOf(ComponentAdd::fromArray($hand->getFile(), $data));
						foreach ($exact as $class) {
							$items[] = new ObjectType($class);
						}

						foreach ($items as $item) {
							$elements = TypeCombinator::intersect($item, $component);
							if (
								(!$elements instanceof NeverType && (isset($fed[4]) || $this->mayBe(
									[[$elements], []],
									$object,
								)))
								|| (isset($fed[4]) && ComponentTypes::mayContainComponent(
									$item,
									$this->reflectionProvider,
								))
							) {
								return $this->given(true, $file);
							}
						}

						continue;
					}

					[$types, $exact] = $this->typeOf($hand);
					foreach ($exact as $class) {
						$types[] = new ObjectType($class);
					}

					foreach ($types as $type) {
						$part = TypeCombinator::intersect($type, $component);
						if (!$part instanceof NeverType) {
							$given = isset($fed[4]) || isset($fed[3]) ? $component : $part;
							if ($this->mayBe([[$given], []], $object)) {
								return $this->given(false, $file);
							}
						}

						if ((!isset($fed[3]) && !isset($fed[4])) || $type->isIterable()->no()) {
							continue;
						}

						if (isset($fed[4]) && ComponentTypes::mayContainComponent($type, $this->reflectionProvider)) {
							return $this->given(true, $file);
						}

						$value = $type->getIterableValueType();
						$elements = $value instanceof MixedType
							? new NeverType()
							: TypeCombinator::intersect($value, $component);
						if (
							!$elements instanceof NeverType
							&& (isset($fed[4]) || $this->mayBe([[$elements], []], $object))
						) {
							return $this->given(true, $file);
						}
					}
				}
			}
		}

		return null;
	}

	// fedGiven() over what the workers resolved, every file's calls collected (a file no worker analysed is judged by
	// reflection).

	/**
	 * @param list<FedParameter> $feds
	 * @param Profile $profile
	 */
	private function resolvedFedGiven(array $feds, string $className, array $profile): ?string
	{
		foreach ($this->facts() as [, , , , $fileResolved]) {
			if ($fileResolved === null) {
				throw new NeedsReflection();
			}
		}

		$arguments = $this->source->arguments();
		foreach ($feds as $fed) {
			foreach ($arguments[ComponentRemovals::argumentKey($fed[0], $fed[1])] ?? [] as [$argument, $file]) {
				if (!ComponentRemovals::feeds($fed, $argument)) {
					continue;
				}

				$classes = isset($fed[4]) || $argument[3] === null ? null : $argument[3];
				foreach ($classes ?? [null] as $described) {
					if (
						$described === null
						|| ClassProfiles::related(
							$described[0],
							ComponentRemovals::profileOf($described),
							$className,
							$profile,
						)
					) {
						return $this->given(($argument[5] ?? false) === true, $file);
					}
				}
			}
		}

		return null;
	}

	// Whether a call of a file no worker analysed may run the method or the function declaring the parameter at its
	// position: by its name, on a receiver that may be of a class resolving the method to one of the ancestors.

	/**
	 * @param FedParameter $fed
	 */
	private function handReaches(ComponentAdd $hand, array $fed): bool
	{
		$position = $hand->getPosition();
		if ($position !== $fed[1] && $position !== ComponentAdd::NAMED) {
			return false;
		}

		$callee = $hand->getCallee();
		if ($callee[0] === 'func') {
			if ($fed[2] !== []) {
				return false;
			}

			foreach ([$callee[1], substr($callee[1], (int) strrpos('\\' . $callee[1], '\\'))] as $candidate) {
				$node = new Name($candidate);
				if ($this->reflectionProvider->hasFunction($node, null)) {
					return strtolower($this->reflectionProvider->getFunction($node, null)->getName()) === $fed[0];
				}
			}

			return strtolower(ltrim($callee[1], '\\')) === $fed[0];
		}

		if ($fed[2] === []) {
			return false;
		}

		if ($callee[0] === 'static') {
			return strtolower($callee[2]) === $fed[0]
				&& $this->declaredBy($this->className($callee[1], $hand->getClass()), $callee[2], $fed[2]);
		}

		if (strtolower($callee[1]) !== $fed[0]) {
			return false;
		}

		if (($callee[2] ?? '') === 'class') {
			return true;
		}

		$receiver = $this->typeOfOrigin(array_slice($callee, 2), $hand->getClass(), 0);
		if ($receiver === null) {
			return false;
		}

		$classes = $receiver->getObjectClassNames();
		foreach ($classes as $class) {
			if ($this->declaredBy($class, $callee[1], $fed[2])) {
				return true;
			}
		}

		return $classes === [];
	}

	/**
	 * @param list<string>|null $ancestors
	 */
	private function declaredBy(?string $className, string $method, ?array $ancestors): bool
	{
		if ($ancestors === null || $className === null || !$this->reflectionProvider->hasClass($className)) {
			return true;
		}

		$class = $this->reflectionProvider->getClass($className);
		if (!$class->hasMethod($method)) {
			return true;
		}

		$declaring = $class->getMethod($method, new OutOfClassScope())->getDeclaringClass()->getName();

		return in_array(strtolower($declaring), $ancestors, true);
	}

	private function given(bool $collection, string $file): string
	{
		return sprintf(
			' (an untyped parameter given %s in %s)',
			$collection ? 'a collection of components' : 'a component',
			$this->relative($file),
		);
	}

	private function relative(string $file): string
	{
		$relative = strncmp($file, $this->root, strlen($this->root)) === 0 ? substr($file, strlen($this->root)) : $file;

		return str_replace('\\', '/', $relative);
	}

	// The declared types of the fact's own method or function, PHPDoc included, its return only where it counts.
	private function documentsComponent(ComponentAdd $add, bool $return): bool
	{
		$member = $add->getMember();
		$class = $add->getClass();
		if (substr($member, -strlen(ComponentAdd::CLOSURE)) === ComponentAdd::CLOSURE) {
			return true;
		}

		if ($class !== null) {
			if (!$this->reflectionProvider->hasClass($class)) {
				return true;
			}

			$reflection = $this->reflectionProvider->getClass($class);
			if (!$reflection->hasNativeMethod($member)) {
				return true;
			}

			$variant = $reflection->getNativeMethod($member)->getVariants()[0];
		} else {
			$name = new Name($member);
			if (!$this->reflectionProvider->hasFunction($name, null)) {
				return true;
			}

			$variant = $this->reflectionProvider->getFunction($name, null)->getVariants()[0];
		}

		if ($return && $this->isComponentType($variant->getReturnType())) {
			return true;
		}

		foreach ($variant->getParameters() as $parameter) {
			if ($this->isComponentType($parameter->getType())) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param list<string> $origin
	 */
	private function callShowsComponent(array $origin, ?string $owner): bool
	{
		$type = $this->typeOfOrigin($origin, $owner, 0);
		if ($type === null || self::isData($type)) {
			return false;
		}

		if ($this->isComponentType($type)) {
			return true;
		}

		if (!$type instanceof MixedType) {
			return false;
		}

		// A known callee declaring no return type may return anything, a component too.
		$kind = $origin[0] ?? '';
		if ($kind === 'call') {
			$receiver = $this->typeOfOrigin(array_slice($origin, 2), $owner, 0);

			return $receiver !== null && !$receiver instanceof MixedType && $receiver->getObjectClassNames() !== [];
		}

		return $kind === 'func' || $kind === 'static';
	}

	private function isComponentType(Type $type): bool
	{
		if ($type instanceof MixedType) {
			return false;
		}

		$classes = $type->getObjectClassNames();
		foreach ($classes as $class) {
			if (
				!$this->reflectionProvider->hasClass($class)
				|| $this->reflectionProvider->getClass($class)->is(IComponent::class)
			) {
				return true;
			}
		}

		return $classes === [] && TypeCombinator::removeNull($type)->isObject()->yes();
	}

	/**
	 * @param list<string> $classes
	 */
	private function mayBeAny(array $classes, ObjectType $object): bool
	{
		foreach ($classes as $class) {
			$type = new ObjectType($class);
			if (!$type->isSuperTypeOf($object)->no() || !$object->isSuperTypeOf($type)->no()) {
				return true;
			}
		}

		return false;
	}

	private static function callsConstructor(ComponentAdd $add): bool
	{
		$callee = $add->getCallee();

		return $callee[0] === 'new'
			|| ($callee[0] === 'static' && strtolower($callee[2]) === '__construct')
			|| ($callee[0] === 'method' && strtolower($callee[1]) === '__construct');
	}

	private static function callsOnThis(ComponentAdd $add): bool
	{
		$callee = $add->getCallee();

		return ($callee[0] === 'method' && count($callee) === 3 && $callee[2] === 'this')
			|| ($callee[0] === 'static' && in_array(strtolower($callee[1]), ['self', 'static'], true));
	}

	private function callsOwnMethod(ComponentAdd $add): bool
	{
		$class = $add->getClass();
		$callee = $add->getCallee();

		return $class !== null
			&& self::callsOnThis($add)
			&& $this->hierarchy()->declaresOnce($class, $callee[0] === 'method' ? $callee[1] : $callee[2])
			&& $this->isFirstParty($add->getFile());
	}

	// What the value of a fact may be, kept with the fact; a fact whose value cannot be an object is dropped.

	/**
	 * @param array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}|null $value
	 * @return array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}
	 */
	private function valueOf(int $index, int $at, ComponentAdd $add, ?array $value, Type $any): array
	{
		if ($value === null) {
			$value = $this->typeOf($add);
			if ($this->mayBe($value, $any) || $this->fedsOf($add) !== []) {
				$record = $this->facts[$index][2][$at] ?? null;
				$resolved = is_array($record) ? $record[2] ?? null : null;
				$this->facts[$index][2][$at] = $resolved === null ? [$add, $value] : [$add, $value, $resolved];
			} else {
				unset($this->facts[$index][2][$at]);
			}
		}

		return $value;
	}

	/**
	 * @param list<ParameterReflection> $parameters
	 */
	private function accepts(array $parameters, ComponentAdd $add, Type $object): bool
	{
		$parameter = null;
		if ($add->getPosition() >= 0) {
			$parameter = $parameters[$add->getPosition()] ?? null;
			if ($parameter === null && $parameters !== [] && $parameters[count($parameters) - 1]->isVariadic()) {
				$parameter = $parameters[count($parameters) - 1];
			}
		} elseif ($add->getPosition() === ComponentAdd::NAMED) {
			foreach ($parameters as $candidate) {
				if ($candidate->getName() === $add->getArgumentName()) {
					$parameter = $candidate;
				}
			}
		}

		return $parameter === null
			|| (!self::isData($parameter->getType()) && !$parameter->getType()->isSuperTypeOf($object)->no());
	}

	// A type declared `mixed` explicitly, natively or by PHPDoc, is data (scalars, arrays, stdClass), never a container
	// (ruling of 2026-11-25); a missing type is not, and nor is a template type.
	public static function isData(Type $type): bool
	{
		return $type instanceof MixedType && !$type instanceof TemplateType && $type->isExplicitMixed();
	}

	// The code a call may run that the index does not read, with its parameters where they are known: a vendor body
	// outside nette/*, a call the index cannot resolve, and nette/application's form constructor, which adds the form
	// to its first argument.

	// Whether the call's receiver was typed as a class not declaring the method, whose implementations callees() names:
	// the classes PHPStan types a site as decide among them, as for a receiver the syntax cannot type.
	private function decides(ComponentAdd $add): bool
	{
		$key = $this->traitUser . "\2" . $add->getClass() . "\0" . implode("\1", $add->getCallee());

		return isset($this->implemented[$key]);
	}

	/**
	 * @return list<array{string, list<ParameterReflection>|null}>
	 */
	private function callees(ComponentAdd $add): array
	{
		$key = $this->traitUser . "\2" . $add->getClass() . "\0" . implode("\1", $add->getCallee());
		if (isset($this->callees[$key])) {
			return $this->callees[$key];
		}

		$callee = $add->getCallee();
		$targets = [];
		$enumerations = $this->enumerations;
		try {
			switch ($callee[0] ?? '') {
				case 'new':
					$targets = $this->constructorOf($this->className($callee[1], $add->getClass()));

					break;
				case 'static':
					$class = $this->className($callee[1], $add->getClass());
					$targets = strtolower($callee[2]) === '__construct'
						? $this->constructorOf($class)
						: $this->methodOf($class, $callee[2]);

					break;
				case 'method':
					if (($callee[2] ?? '') === 'class') {
						$targets = [[self::CLASS_RECEIVER, null]];

						break;
					}

					$receiver = $this->typeOfOrigin(array_slice($callee, 2), $add->getClass(), 0);
					$classes = $receiver === null ? [] : $receiver->getObjectClassNames();
					if ($receiver instanceof MixedType) {
						$targets = $this->componentContext(array_slice($callee, 2), $add)
							? [[self::UNTYPED_RECEIVER, null]]
							: [];
					} elseif ($receiver !== null && $classes === []) {
						$targets = [[self::OBJECT_RECEIVER, null]];
					}

					foreach ($classes as $class) {
						foreach ($this->methodOf($class, $callee[1]) as $target) {
							$targets[] = $target;
						}
					}

					break;
				case 'func':
					$targets = $this->functionOf($callee[1]);

					break;
				default:
					$targets = [['a call the analysis cannot resolve', null]];
			}
		} catch (NeedsEveryFile $e) {
			throw $e;
		} catch (Throwable $e) { // @codeCoverageIgnore reflection throwing on malformed vendor code
			$targets = [['a call the analysis cannot resolve', null]]; // @codeCoverageIgnore reflection throwing on malformed vendor code
		}

		if ($this->enumerations !== $enumerations) {
			$this->implemented[$key] = true;
		}

		return $this->callees[$key] = $targets;
	}

	/**
	 * @return list<array{string, list<ParameterReflection>|null}>
	 */
	private function constructorOf(?string $className): array
	{
		if ($className === null || !$this->reflectionProvider->hasClass($className)) {
			return [[$className ?? 'a class the analysis does not know', null]];
		}

		$class = $this->reflectionProvider->getClass($className);
		$constructor = $class->getNativeReflection()->getConstructor();
		if ($constructor === null) {
			return [];
		}

		$declaring = $constructor->getDeclaringClass()->getName();
		if ($declaring === self::NETTE_FORM) {
			return [[self::NETTE_FORM, null]];
		}

		$file = $constructor->getFileName();
		if (
			($file !== false && ($this->isFirstParty($file) || !$this->packages->mayAdd($file)))
			|| self::addsNothing($declaring)
			|| ($constructor->isInternal() && !self::runsCode($declaring, '__construct'))
		) {
			return [];
		}

		return [[
			$declaring . '::__construct()',
			$class->getConstructor()->getVariants()[0]->getParameters(),
		]];
	}

	/**
	 * @return list<array{string, list<ParameterReflection>|null}>
	 */
	private function methodOf(?string $className, string $method): array
	{
		if ($className === null || !$this->reflectionProvider->hasClass($className)) {
			return [[$className ?? 'a class the analysis does not know', null]];
		}

		$class = $this->reflectionProvider->getClass($className);
		$native = $class->getNativeReflection();
		if (!$native->hasMethod($method)) {
			$call = $native->hasMethod('__call') ? $native->getMethod('__call') : null;
			if ($call === null && !self::runsCode('Reflection', $method)) {
				return $this->implementationsOf($class, $method);
			}

			$callFile = $call === null ? false : $call->getFileName();

			return $call !== null
				&& (self::addsNothing(self::declarer($call)) || ($callFile !== false && !$this->packages->mayAdd(
					$callFile,
				)))
				? []
				: [[sprintf('%s::%s()', $className, $method), null]];
		}

		return $this->declaredMethod($class, $method);
	}

	/**
	 * @return list<array{string, list<ParameterReflection>|null}>
	 */
	private function declaredMethod(ClassReflection $class, string $method): array
	{
		$reflection = $class->getNativeReflection()->getMethod($method);
		$declaring = self::declarer($reflection);
		$file = $reflection->getFileName();
		if (
			($file !== false && ($this->isFirstParty($file) || !$this->packages->mayAdd($file)))
			|| self::addsNothing($declaring)
			|| ($reflection->isInternal() && !self::runsCode($declaring, $reflection->getName()))
		) {
			return [];
		}

		return [[
			sprintf('%s::%s()', $declaring, $reflection->getName()),
			$class->getNativeMethod($method)->getVariants()[0]->getParameters(),
		]];
	}

	// A method the receiver's type does not declare, nor `__call()`, runs on an object of a subtype declaring it or using
	// a trait that does: a final class has none. First-party ones are read, the others are found among the files the
	// autoloaders load outside first-party code (MethodImplementations). A class implementing an interface receiver that
	// inherits the method from an ancestor not implementing it is not seen (an assumption, as no file declaring the
	// method names the interface).

	/**
	 * @return list<array{string, list<ParameterReflection>|null}>
	 */
	private function implementationsOf(ClassReflection $receiver, string $method): array
	{
		$this->enumerations++;
		$native = $receiver->getNativeReflection();
		if ($native->isFinal() || $receiver->isEnum()) {
			return [];
		}

		$targets = [];
		foreach ($this->implementations->filesDeclaring($method) as $file) {
			foreach ($this->implementations->classesIn($file) as $name) {
				if (!$this->reflectionProvider->hasClass($name)) {
					continue;
				}

				$candidate = $this->reflectionProvider->getClass($name);
				$candidateNative = $candidate->getNativeReflection();
				if (
					$candidate->isInterface()
					|| !($candidate->isTrait() || $candidate->is($receiver->getName()))
				) {
					continue;
				}

				$declared = $candidateNative->hasMethod($method) ? $candidateNative->getMethod($method) : null;
				if ($declared === null && $candidateNative->hasMethod('__call')) {
					$call = $candidateNative->getMethod('__call');
					if (
						$call->getFileName() === $file
						&& !$call->isAbstract()
						&& !self::addsNothing(self::declarer($call))
						&& $this->packages->mayAdd($file)
						&& !$this->isFirstParty($file)
					) {
						$targets[] = [sprintf('%s::%s()', $name, $method), null];
					}

					continue;
				}

				if ($declared === null || $declared->getFileName() !== $file || $declared->isAbstract()) {
					continue;
				}

				foreach ($this->declaredMethod($candidate, $method) as $target) {
					if (!in_array($target, $targets, true)) {
						$targets[] = $target;
					}
				}
			}
		}

		return $targets;
	}

	/**
	 * @return list<array{string, list<ParameterReflection>|null}>
	 */
	private function functionOf(string $name): array
	{
		foreach ([$name, substr($name, (int) strrpos('\\' . $name, '\\'))] as $candidate) {
			$node = new Name($candidate);
			if (!$this->reflectionProvider->hasFunction($node, null)) {
				continue;
			}

			$function = $this->reflectionProvider->getFunction($node, null);
			$file = $function->getFileName();
			if (
				$function->isBuiltin()
				|| ($file !== null && ($this->isFirstParty($file) || !$this->packages->mayAdd($file)))
			) {
				return [];
			}

			return [[$function->getName() . '()', $function->getVariants()[0]->getParameters()]];
		}

		return [[$name . '()', null]];
	}

	// What the value of a site may be: the declared types it may have, and the classes a `new` creates exactly.

	/**
	 * @return array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}
	 */
	private function typeOf(ComponentAdd $add): array
	{
		if (!$this->local) {
			$this->statistics->typed++;
		}

		$types = [];
		$exact = [];
		$children = null;
		$formParts = null;
		$saved = $this->fluentHops;
		$this->fluentHops = [];
		try {
			foreach ($add->getOrigins() as $origin) {
				$before = count($types) + count($exact);
				$this->typeOfOne($add, $origin, $types, $exact);
				if (count($types) + count($exact) > $before) {
					$children = ($children ?? true) && $this->readsChild($origin, $add->getClass());
					$formParts = $children && ($formParts ?? true) && $this->readsChild(
						$origin,
						$add->getClass(),
						true,
					);
				}
			}

			$hops = array_keys($this->fluentHops ?? []);
		} finally {
			$this->fluentHops = $saved;
		}

		if ($children !== true || (!$this->local && $this->hopsBroken($hops))) {
			return [$types, $exact];
		}

		$value = $formParts === true ? [$types, $exact, true, true] : [$types, $exact, true];
		if ($this->local && $hops !== []) {
			$value[4] = $hops;
		}

		return $value;
	}

	/**
	 * @param list<string> $origin
	 * @param list<Type> $types
	 * @param list<string> $exact
	 */
	private function typeOfOne(ComponentAdd $add, array $origin, array &$types, array &$exact): void
	{
		if (($origin[0] ?? '') === 'param' && $add->getClass() !== null) {
			$declaredOrigin = array_slice($origin, 2);
			$declared = $this->typeOfOrigin($declaredOrigin, $add->getClass(), 0);
			$passed = $declared === null ? null : $this->passedTo(
				$add->getClass(),
				(int) $origin[1],
				$declared,
				implode("\1", $declaredOrigin),
			);
			if ($passed !== null) {
				$types = array_merge($types, $passed[0]);
				$exact = array_merge($exact, $passed[1]);

				return;
			}
		}

		if (($origin[0] ?? '') === 'new') {
			$class = $this->className($origin[1], $add->getClass());
			if ($class !== null && $this->reflectionProvider->hasClass($class)) {
				$exact[] = $class;

				return;
			}
		}

		$type = $this->typeOfOrigin($origin, $add->getClass(), 0);
		if (
			$type !== null
			&& !self::isData($type)
			&& (!$type instanceof MixedType || $this->componentContext($origin, $add))
		) {
			$types[] = $type;
		}
	}

	// Whether a variable of these origins PHPStan types as `mixed` with no declaration may be a container, by the rules
	// a site of a fact follows (typeOfOne()): an untyped value only in component context, an explicit `mixed` never. A
	// constructor's parameter counts by its declared type: the calls passing it are followed by the removals' own data
	// (ComponentArgumentCollector).

	/**
	 * @param list<list<string>> $origins
	 */
	public function untypedMayBeContainer(?string $class, string $member, array $origins): bool
	{
		$site = ComponentAdd::fromArray('', [ComponentAdd::ADD, $class, $member, [], [], [], 0, [], null, []]);
		try {
			foreach ($origins as $origin) {
				$types = [];
				$exact = [];
				$this->typeOfOne(
					$site,
					($origin[0] ?? '') === 'param' ? array_slice($origin, 2) : $origin,
					$types,
					$exact,
				);
				if ($exact !== []) {
					return true;
				}

				foreach ($types as $type) {
					if (!$type->isObject()->no()) {
						return true;
					}
				}
			}
		} catch (NeedsEveryFile $e) {
			return true;
		}

		return false;
	}

	// The untyped parameters a variable of these origins is, or is read from, where its body shows no component (fedsOf()),
	// for the removals.

	/**
	 * @param list<list<string>> $origins
	 * @return list<FedParameter>
	 */
	public function fedsOfOrigins(?string $class, string $member, array $origins): array
	{
		try {
			return $this->fedsOf(
				ComponentAdd::fromArray('', [ComponentAdd::ADD, $class, $member, $origins, [], [], 0, [], null, []]),
			);
		} catch (NeedsEveryFile $e) {
			return [];
		}
	}

	// Whether an untyped property of objects of these classes may hold a component, or with $elements an element of it at
	// any depth may be one (ruling of 2026-12-06: "That should be data, unless proven component"); null where it is not
	// a property this judges — not declared on one of the classes, a declared type, static, of a trait or an anonymous
	// class —, which keeps the rules of component context.

	/**
	 * @param list<string> $classes
	 */
	public function propertyMayHold(array $classes, string $property, bool $elements): ?bool
	{
		if ($classes === []) {
			return null;
		}

		$holds = false;
		foreach ($classes as $className) {
			if (!$this->reflectionProvider->hasClass($className)) {
				return null;
			}

			$class = $this->reflectionProvider->getClass($className);
			if ($class->isTrait() || !$class->hasNativeProperty($property)) {
				return null;
			}

			$type = $class->getNativeProperty($property)->getReadableType();
			if (!$type instanceof MixedType || $type instanceof TemplateType || $type->isExplicitMixed()) {
				return null;
			}

			$native = $class->getNativeReflection();
			if (!$native->hasProperty($property)) {
				return null;
			}

			$reflection = $native->getProperty($property);
			if ($reflection->isStatic() || $reflection->hasType()) {
				return null;
			}

			$declaring = $reflection->getDeclaringClass()->getName();
			if (!$this->reflectionProvider->hasClass($declaring)) {
				return null;
			}

			$declaringClass = $this->reflectionProvider->getClass($declaring);
			if ($declaringClass->isAnonymous() || $declaringClass->isTrait()) {
				return null;
			}

			$holds = $holds || $this->untypedPropertyMayHold(
				$declaringClass,
				$property,
				$reflection->isPrivate() ? 'private' : ($reflection->isProtected() ? 'protected' : 'public'),
				$elements,
			);
		}

		return $holds;
	}

	// A write the analysis cannot see — by code outside the class to a public property, by a subclass to a protected
	// property of a class that is not final, by a file it cannot read — may give anything, so the property counts. The
	// writes read are those of the declaring class, its traits and, for a protected property, its first-party ancestors,
	// on any object (`$other->items` too); a write it cannot judge (a reference, a destructuring, a property named by an
	// expression, a call that may take it by reference) counts. A default value is a constant expression, no object.
	private function untypedPropertyMayHold(
		ClassReflection $declaring,
		string $property,
		string $visibility,
		bool $elements
	): bool
	{
		if ($visibility === 'public' || ($visibility === 'protected' && !$declaring->isFinalByKeyword())) {
			return true;
		}

		$key = strtolower($declaring->getName()) . "\0" . $property . "\0" . ($elements ? 'e' : '');
		if (array_key_exists($key, $this->properties)) {
			if ($this->properties[$key] === null) {
				$this->propertyCycles++;

				return false;
			}

			return $this->properties[$key];
		}

		$this->properties[$key] = null;
		$cycles = $this->propertyCycles;
		$this->propertyDepth++;
		try {
			$holds = $this->writesShowComponent($declaring, $property, $visibility, $elements);
		} catch (NeedsEveryFile $e) {
			$holds = true;
		} finally {
			$this->propertyDepth--;
		}

		if ($this->cyclesSince($cycles) && $this->propertyDepth > 0 && !$holds) {
			// Judged while an outer property was still open, whose writes may yet show a component.
			unset($this->properties[$key]);

			return false;
		}

		return $this->properties[$key] = $holds;
	}

	// Whether a judgement since then met a property still being judged.
	private function cyclesSince(int $cycles): bool
	{
		return $this->propertyCycles !== $cycles;
	}

	private function writesShowComponent(
		ClassReflection $declaring,
		string $property,
		string $visibility,
		bool $elements
	): bool
	{
		$writes = $this->writesOf($declaring, $property, $visibility);
		if ($writes === null) {
			return true;
		}

		foreach ($writes as [$class, $member, $kind, $origins, $position]) {
			if (
				$kind === ComponentAddExtractor::WRITE_UNKNOWN
				|| ($elements && $kind === ComponentAddExtractor::WRITE_UNKNOWN_ELEMENT)
				|| (
					(
						$kind === ComponentAddExtractor::WRITE_VALUE
						|| ($elements && $kind === ComponentAddExtractor::WRITE_ELEMENT)
					)
					&& $this->valueShowsComponent((string) $class, $member, $origins, $elements)
				)
				|| (
					(
						$kind === ComponentAddExtractor::WRITE_ARGUMENT
						|| ($elements && $kind === ComponentAddExtractor::WRITE_ELEMENT_ARGUMENT)
					)
					&& $this->mayTakeByReference($origins[0] ?? ['unknown'], $position, (string) $class)
				)
			) {
				return true;
			}
		}

		return false;
	}

	// The writes of the code allowed to write the property: the declaring class, its traits and, for a protected
	// property, its first-party ancestors; null where a file of them cannot be read.

	/**
	 * @return list<PropertyWrite>|null
	 */
	private function writesOf(ClassReflection $declaring, string $property, string $visibility): ?array
	{
		$readers = [$declaring];
		if ($visibility === 'protected') {
			foreach ($declaring->getParents() as $parent) {
				$parentFile = $parent->getFileName();
				if ($parentFile !== null && $this->isFirstParty($parentFile)) {
					$readers[] = $parent;
				}
			}
		}

		$names = [];
		$files = [];
		foreach ($readers as $reader) {
			foreach ([$reader, ...self::ownTraits($reader)] as $code) {
				$names[strtolower($code->getName())] = true;
				$file = $code->getFileName();
				if ($file === null || strncmp($file, 'phar://', 7) === 0 || !is_file($file)) {
					return null;
				}

				$files[$file] = true;
			}
		}

		$found = [];
		foreach (array_keys($files) as $file) {
			$this->bodiesRead[$file] = true;
			$writes = $this->propertyWrites[$file . "\0" . $property] ??= (new ComponentAddExtractor())->propertyWrites(
				$this->parser->parseFile($file),
				$property,
			);
			foreach ($writes as $write) {
				if ($write[0] !== null && isset($names[strtolower($write[0])])) {
					$found[] = $write;
				}
			}
		}

		return $found;
	}

	// The untyped parameters whose values the writes of a property of these classes give it, where the property is
	// judged (propertyMayHold()) as holding none: the class and the method and the position, which the removals follow to
	// the calls giving them a component.

	/**
	 * @param list<string> $classes
	 * @return list<array{string, string, int}>
	 */
	public function propertyParameters(array $classes, string $property): array
	{
		if ($this->propertyMayHold($classes, $property, false) !== false) {
			return [];
		}

		$parameters = [];
		foreach ($classes as $className) {
			$reflection = $this->reflectionProvider->getClass($className)->getNativeReflection()->getProperty(
				$property,
			);
			$declaring = $this->reflectionProvider->getClass($reflection->getDeclaringClass()->getName());
			$writes = $this->writesOf($declaring, $property, $reflection->isPrivate() ? 'private' : 'protected');
			foreach ($writes ?? [] as [$class, , $kind, , , $parameter]) {
				if ($kind !== ComponentAddExtractor::WRITE_VALUE || $parameter === null) {
					continue;
				}

				// A method of a trait is the using class's.
				$owner = (string) $class;
				if (
					$this->reflectionProvider->hasClass($owner)
					&& $this->reflectionProvider->getClass($owner)->isTrait()
				) {
					$owner = $declaring->getName();
				}

				$fed = [$owner, $parameter[0], $parameter[1]];
				if (!in_array($fed, $parameters, true)) {
					$parameters[] = $fed;
				}
			}
		}

		return $parameters;
	}

	// The traits a class uses itself, and those they use.

	/**
	 * @return list<ClassReflection>
	 */
	private static function ownTraits(ClassReflection $class): array
	{
		$traits = [];
		foreach ($class->getTraits() as $trait) {
			$traits[] = $trait;
			foreach (self::ownTraits($trait) as $used) {
				$traits[] = $used;
			}
		}

		return $traits;
	}

	// Whether a written value is proved a component: a `new` of a component class, a type whose object part is a
	// component class or an object of no known class, an untyped value in component context; with $elements also what an
	// array or an iterable of it may hold (ComponentTypes).

	/**
	 * @param list<list<string>> $origins
	 */
	private function valueShowsComponent(string $class, string $member, array $origins, bool $elements): bool
	{
		$site = ComponentAdd::fromArray('', [ComponentAdd::ADD, $class, $member, [], [], [], 0, [], null, []]);
		foreach ($origins as $origin) {
			$types = [];
			$exact = [];
			$this->typeOfOne($site, ($origin[0] ?? '') === 'param' ? array_slice($origin, 2) : $origin, $types, $exact);
			foreach ($exact as $created) {
				if (
					!$this->reflectionProvider->hasClass($created)
					|| $this->reflectionProvider->getClass($created)->is(IComponent::class)
				) {
					return true;
				}
			}

			foreach ($types as $type) {
				if (
					$type instanceof MixedType
					|| ComponentTypes::isComponent($type, $this->reflectionProvider)
					|| ($elements && ComponentTypes::mayContainComponent($type, $this->reflectionProvider))
				) {
					return true;
				}
			}
		}

		return false;
	}

	// Whether a call handed the property may take it by reference: a parameter so declared, or a callee not known.

	/**
	 * @param list<string> $callee
	 */
	private function mayTakeByReference(array $callee, int $position, string $owner): bool
	{
		$kind = $callee[0] ?? '';
		$variants = [];
		if ($kind === 'func') {
			foreach ([$callee[1], substr($callee[1], (int) strrpos('\\' . $callee[1], '\\'))] as $candidate) {
				$node = new Name($candidate);
				if ($this->reflectionProvider->hasFunction($node, null)) {
					$variants[] = $this->reflectionProvider->getFunction($node, null)->getVariants()[0];

					break;
				}
			}
		} else {
			if ($kind === 'method') {
				$receiver = $this->typeOfOrigin(array_slice($callee, 2), $owner, 0);
				$classes = $receiver === null ? [] : TypeCombinator::removeNull($receiver)->getObjectClassNames();
				$method = $callee[1];
			} elseif ($kind === 'static' || $kind === 'new') {
				$class = $this->className($callee[1], $owner);
				$classes = $class === null ? [] : [$class];
				$method = $kind === 'new' ? '__construct' : $callee[2];
			} else {
				return true;
			}

			if ($classes === []) {
				return true;
			}

			foreach ($classes as $className) {
				if (
					!$this->reflectionProvider->hasClass($className)
					|| !$this->reflectionProvider->getClass($className)->hasNativeMethod($method)
				) {
					return true;
				}

				$variants[] = $this->reflectionProvider->getClass($className)->getNativeMethod(
					$method,
				)->getVariants()[0];
			}
		}

		if ($variants === []) {
			return true;
		}

		foreach ($variants as $variant) {
			$parameters = $variant->getParameters();
			$parameter = $parameters[$position] ?? null;
			if ($parameter === null && $parameters !== [] && $parameters[count($parameters) - 1]->isVariadic()) {
				$parameter = $parameters[count($parameters) - 1];
			}

			if ($parameter === null ? $variant->isVariadic() : !$parameter->passedByReference()->no()) {
				return true;
			}
		}

		return false;
	}

	// A child read from a container — `$c['x']`, getComponent(), offsetGet(), a createComponent<Name>() result, an
	// iteration of getComponents() or getControls() — is never a presenter (ruling of 2026-11-25): the analysis does not
	// support a presenter attached as a child, although Nette does not forbid it.

	/**
	 * @param list<string> $origin
	 */
	private function readsChild(array $origin, ?string $owner, bool $ofForm = false, bool $parents = true): bool
	{
		$kind = $origin[0] ?? '';
		if (($kind === 'prop' || $kind === 'property') && strtolower($origin[1] ?? '') === 'parent') {
			return $parents && $this->parentIsFormPart($kind === 'prop' ? array_slice($origin, 2) : ['this'], $owner);
		}

		if ($kind === 'child') {
			return !$ofForm || $this->childOfForm($origin[1] ?? '', $owner);
		}

		if ($kind === 'iter') {
			$inner = array_slice($origin, 1);
			$method = strtolower($inner[1] ?? '');

			return ($inner[0] ?? '') === 'call'
				&& ($method === 'getcomponents' || $method === 'getcontrols')
				&& $this->isContainer(array_slice($inner, 2), $owner, $ofForm);
		}

		if ($kind === 'dim') {
			return $this->isContainer(array_slice($origin, 1), $owner, $ofForm);
		}

		if ($kind !== 'call') {
			return false;
		}

		$method = strtolower($origin[1] ?? '');
		if (
			$method === 'getcomponent'
			|| $method === 'offsetget'
			|| strncmp($method, 'createcomponent', 15) === 0
		) {
			return $this->isContainer(array_slice($origin, 2), $owner, $ofForm);
		}

		if ($method === 'getparent') {
			return $parents && $this->parentIsFormPart(array_slice($origin, 2), $owner);
		}

		// A fluent call keeps the child it is called on only where the method returns `$this` on every return (ruling
		// 2026-11-26); a nullsafe call gives that child or null, which is no component.
		$receiver = array_slice($origin, 2);

		return $receiver !== []
			&& $this->readsChild($receiver, $owner, $ofForm, $parents)
			&& $this->returnsThis($receiver, $origin[1] ?? '', $owner);
	}

	// The parent of a form part is a form container, never an application component (ruling 2026-11-26): of a form
	// control, of a child read from a form container, and of a form container that cannot be a form. A form part that is
	// itself a parent may be the form, whose parent is an application component.

	/**
	 * @param list<string> $receiver
	 */
	private function parentIsFormPart(array $receiver, ?string $owner): bool
	{
		if ($receiver === []) {
			return false;
		}

		if ($this->readsChild($receiver, $owner, true, false)) {
			return true;
		}

		$type = $this->typeOfOrigin($receiver, $owner, 0);
		if ($type === null || $type instanceof MixedType) {
			return false;
		}

		$type = TypeCombinator::removeNull($type);
		if ((new ObjectType(FormsControl::class))->isSuperTypeOf($type)->yes()) {
			return (new ObjectType(ApplicationComponent::class))->isSuperTypeOf($type)->no()
				&& (new ObjectType(FormsContainer::class))->isSuperTypeOf($type)->no();
		}

		return (new ObjectType(FormsContainer::class))->isSuperTypeOf($type)->yes()
			&& (new ObjectType(FormsForm::class))->isSuperTypeOf($type)->no();
	}

	// Whether the container a child path of `$this` reads its last name from is a form container: `$this` for one name,
	// else the child the path before it names, by the tree.
	private function childOfForm(string $path, ?string $owner): bool
	{
		if ($owner === null) {
			return false;
		}

		$at = strrpos($path, '-');
		if ($at === false) {
			return $this->reflectionProvider->hasClass($owner)
				&& $this->reflectionProvider->getClass($owner)->is(FormsContainer::class);
		}

		$answer = $this->children->childOf($owner, substr($path, 0, $at));
		if ($answer === null || $answer->getClasses() === []) {
			return false;
		}

		foreach ($answer->getClasses() as $class) {
			if (
				!$this->reflectionProvider->hasClass($class)
				|| !$this->reflectionProvider->getClass($class)->is(FormsContainer::class)
			) {
				return false;
			}
		}

		return true;
	}

	// Whether the method each class the receiver may be resolves to returns `$this` on every return, read from its body.
	// Each class and method it relied on is a hop (fluentHops), which a known subclass overriding the method not to
	// return `$this` breaks (hopsBroken(), ruling 2026-11-26); an override the analysis does not know is taken to return
	// `$this` too.

	/**
	 * @param list<string> $receiver
	 */
	private function returnsThis(array $receiver, string $method, ?string $owner): bool
	{
		// A fluent call returning `$this` is the object it is called on, of that object's classes.
		$object = $receiver;
		while (
			($object[0] ?? '') === 'call'
			&& count($object) > 2
			&& !in_array(strtolower($object[1]), ['getcomponent', 'offsetget'], true)
			&& strncmp(strtolower($object[1]), 'createcomponent', 15) !== 0
			&& $this->returnsThis(array_slice($object, 2), $object[1], $owner)
		) {
			$object = array_slice($object, 2);
		}

		$type = $this->typeOfOrigin($object, $owner, 0);
		$classes = $type === null ? [] : $type->getObjectClassNames();
		if ($classes === [] || $method === '') {
			return false;
		}

		foreach ($classes as $class) {
			if (!$this->reflectionProvider->hasClass($class)) {
				return false;
			}

			$reflection = $this->reflectionProvider->getClass($class)->getNativeReflection();
			if (!$reflection->hasMethod($method)) {
				return false;
			}

			$native = $reflection->getMethod($method);
			$file = $native->getFileName();
			$line = $native->getStartLine();
			if ($file === false || $line === false) {
				return false;
			}

			$key = $file . "\0" . $line . "\0" . strtolower($method);
			if (!isset($this->returningThis[$key])) {
				$this->returningThis[$key] = $this->bodyReturnsThis($file, $line, $method);
			}

			if ($this->isFirstParty($file)) {
				$this->bodiesRead[$file] = true;
			}

			if (!$this->returningThis[$key]) {
				return false;
			}

			if ($this->fluentHops !== null) {
				$this->fluentHops[strtolower($class) . "\t" . strtolower($method)] = true;
			}
		}

		return true;
	}

	// Whether a known subclass of a hop's class overrides its method not to return `$this` on every return (ruling
	// 2026-11-26): the worker of each first-party class's file says what the class overrides so (fluentOverridesOf()), a
	// class no worker read is reflected.

	/**
	 * @param list<string> $hops
	 */
	private function hopsBroken(array $hops): bool
	{
		foreach ($hops as $hop) {
			if (!isset($this->brokenHops[$hop])) {
				$this->brokenHops[$hop] = $this->breaks($hop);
			}

			if ($this->brokenHops[$hop]) {
				return true;
			}
		}

		return false;
	}

	private function breaks(string $hop): bool
	{
		[$class, $method] = explode("\t", $hop);
		$this->overrides ??= $this->withoutDead($this->source->fluentOverrides());
		foreach ($this->overrides as [$name, $overrides]) {
			if ($overrides === null) {
				$this->reflecting();
				$this->statistics->reflected++;
				$overrides = $this->fluentOverridesOf($name);
			}

			if (
				$overrides !== null
				&& in_array($method, $overrides[1], true)
				&& in_array($class, $overrides[0], true)
			) {
				return true;
			}
		}

		return false;
	}

	// The methods a component class declares that override a method of its parent returning `$this` on every return and
	// do not themselves (an abstract one included), with the class's ancestors; null where it has none.

	/**
	 * @return FluentOverrides|null
	 */
	public function fluentOverridesOf(string $className): ?array
	{
		$className = $this->canonical($className);

		if (!$this->reflectionProvider->hasClass($className)) {
			return null; // @codeCoverageIgnore nondeterministic: depends on how PHPStan splits the files between workers
		}

		$class = $this->reflectionProvider->getClass($className);
		$native = $class->getNativeReflection();
		$parent = $native->getParentClass();
		if ($parent === false || !$class->is(IComponent::class)) {
			return null;
		}

		$methods = [];
		foreach ($native->getMethods() as $method) {
			$name = $method->getName();
			if (
				$method->getDeclaringClass()->getName() !== $native->getName()
				|| $method->isStatic()
				|| $method->isPrivate()
				|| !$parent->hasMethod($name)
			) {
				continue;
			}

			$overridden = $parent->getMethod($name);
			if (
				!$overridden->isPrivate()
				&& $this->methodReturnsThis($overridden->getFileName(), $overridden->getStartLine(), $name)
				&& !$this->methodReturnsThis($method->getFileName(), $method->getStartLine(), $name)
			) {
				$methods[] = strtolower($name);
			}
		}

		if ($methods === []) {
			return null;
		}

		$ancestors = [];
		foreach ($class->getParentClassesNames() as $ancestor) {
			$ancestors[] = strtolower($ancestor);
		}

		return [$ancestors, $methods];
	}

	/**
	 * @param string|false $file
	 * @param int|false $line
	 */
	private function methodReturnsThis($file, $line, string $method): bool
	{
		if ($file === false || $line === false) {
			return false;
		}

		$key = $file . "\0" . $line . "\0" . strtolower($method);

		return $this->returningThis[$key] ??= $this->bodyReturnsThis($file, $line, $method);
	}

	private function bodyReturnsThis(string $file, int $line, string $method): bool
	{
		if (strncmp($file, 'phar://', 7) === 0 || !is_file($file)) {
			return false;
		}

		$found = (new NodeFinder())->findFirst(
			$this->parser->parseFile($file),
			static fn (Node $node): bool => $node instanceof ClassMethod
				&& $node->getStartLine() === $line
				&& $node->name->toLowerString() === strtolower($method),
		);

		return $found instanceof ClassMethod && FunctionReturns::everyReturnsThis($found) === true;
	}

	// The first-party files whose method bodies decided whether a fluent call keeps a child, so far in this process.

	/**
	 * @return list<string>
	 */
	public function bodiesRead(): array
	{
		return array_keys($this->bodiesRead);
	}

	/**
	 * @param list<string> $origin
	 */
	private function isContainer(array $origin, ?string $owner, bool $ofForm = false): bool
	{
		$type = $origin === [] ? null : $this->typeOfOrigin($origin, $owner, 0);

		return $type !== null
			&& (new ObjectType($ofForm ? FormsContainer::class : IContainer::class))->isSuperTypeOf($type)->yes();
	}

	// Whether an object of the class is an application component that is no form part: no child of a form container is
	// (ruling 2026-11-26), as no child read is a presenter.

	/**
	 * @param Profile $profile
	 */
	private static function isApplicationComponent(array $profile): bool
	{
		if ($profile[0] === null) {
			return false;
		}

		$own = [strtolower($profile[0]), ...$profile[2]];

		return in_array(strtolower(ApplicationComponent::class), $own, true)
			&& !in_array(strtolower(FormsContainer::class), $own, true);
	}

	// Whether an object of the class is a presenter, which no child read gives.

	/**
	 * @param Profile $profile
	 */
	private static function isPresenter(array $profile): bool
	{
		$presenter = strtolower(IPresenter::class);

		return $profile[0] !== null
			&& (strtolower($profile[0]) === $presenter || in_array($presenter, $profile[2], true));
	}

	/**
	 * @param list<string> $origin
	 */
	private function typeOfOrigin(array $origin, ?string $owner, int $depth): ?Type
	{
		$key = $this->traitUser . "\2" . $owner . "\0" . implode("\1", $origin);
		if (array_key_exists($key, $this->originTypes)) {
			return $this->originTypes[$key];
		}

		try {
			$type = $this->resolve($origin, $owner, $depth);
		} catch (NeedsEveryFile $e) {
			throw $e;
		} catch (Throwable $e) { // @codeCoverageIgnore reflection or type operations throwing on broken vendor declarations
			$type = new MixedType(); // @codeCoverageIgnore reflection or type operations throwing on broken vendor declarations
		}

		return $this->originTypes[$key] = $type;
	}

	/**
	 * @param list<string> $origin
	 */
	private function resolve(array $origin, ?string $owner, int $depth): ?Type
	{
		if ($depth > 8) {
			return new MixedType();
		}

		switch ($origin[0] ?? '') {
			case 'none':
			case 'arr':
				return null;
			case 'param':
				$declared = $this->typeOfOrigin(array_slice($origin, 2), $owner, $depth + 1);
				$passed = $declared === null || $owner === null
					? null
					: $this->passedTo($owner, (int) $origin[1], $declared);
				if ($passed === null) {
					return $declared;
				}

				$types = $passed[0];
				foreach ($passed[1] as $class) {
					$types[] = new ObjectType($class);
				}

				return $types === [] ? null : TypeCombinator::union(...$types);
			case 'declared':
				// An array parameter whose PHPDoc may name objects, read with its PHPDoc.
				return $this->declaredParameterType($owner, $origin[1], (int) $origin[2]);
			case 'this':
				return $owner === null ? new MixedType() : new ObjectType($owner);
			case 'trait':
				return $this->traitUser !== null ? new ObjectType($this->traitUser) : $this->traitUsers($origin[1]);
			case 'new':
			case 'type':
				$class = $this->className($origin[1], $owner);

				return $class === null || !$this->reflectionProvider->hasClass($class)
					? new MixedType()
					: new ObjectType($class);
			case 'property':
				if ($owner === null || !$this->reflectionProvider->hasClass($owner)) {
					return new MixedType();
				}

				return $this->propertyType($this->reflectionProvider->getClass($owner), $origin[1]);
			case 'prop':
				return $this->onClasses(
					$this->typeOfOrigin(array_slice($origin, 2), $owner, $depth + 1),
					fn (ClassReflection $class): Type => $this->propertyType($class, $origin[1]),
				);
			case 'call':
				return $this->onClasses(
					$this->typeOfOrigin(array_slice($origin, 2), $owner, $depth + 1),
					fn (ClassReflection $class): Type => $this->returnType($class, $origin[1]),
				);
			case 'static':
				$class = $this->className($origin[1], $owner);

				return $class === null || !$this->reflectionProvider->hasClass($class)
					? new MixedType()
					: $this->returnType($this->reflectionProvider->getClass($class), $origin[2]);
			case 'sprop':
				$class = $this->className($origin[1], $owner);
				if ($class === null || !$this->reflectionProvider->hasClass($class)) {
					return new MixedType();
				}

				$reflection = $this->reflectionProvider->getClass($class);

				return $reflection->hasStaticProperty($origin[2])
					? $reflection->getStaticProperty($origin[2])->getReadableType()
					: new MixedType();
			case 'func':
				foreach ([$origin[1], substr($origin[1], (int) strrpos('\\' . $origin[1], '\\'))] as $candidate) {
					$node = new Name($candidate);
					if ($this->reflectionProvider->hasFunction($node, null)) {
						return $this->reflectionProvider->getFunction($node, null)->getVariants()[0]->getReturnType();
					}
				}

				return new MixedType();
			case 'child':
				$answer = $owner === null ? null : $this->children->childOf($owner, $origin[1]);
				if ($answer === null || $answer->getClasses() === []) {
					return new ObjectType(IComponent::class);
				}

				$types = [];
				foreach ($answer->getClasses() as $class) {
					$types[] = new ObjectType($class);
				}

				return TypeCombinator::union(...$types);
			case 'dim':
				$inner = $this->typeOfOrigin(array_slice($origin, 1), $owner, $depth + 1);

				return $inner === null ? null : $inner->getOffsetValueType(new MixedType());
			case 'iter':
				$inner = $this->typeOfOrigin(array_slice($origin, 1), $owner, $depth + 1);

				return $inner === null ? null : $inner->getIterableValueType();
			case 'dims':
				// Any number of element reads and iterations of the value: their types joined until they stop growing.
				$inner = $this->typeOfOrigin(array_slice($origin, 1), $owner, $depth + 1);
				if ($inner === null) {
					return null;
				}

				$read = TypeCombinator::union(
					$inner->getOffsetValueType(new MixedType()),
					$inner->getIterableValueType(),
				);
				for ($i = 0; $i < 8; $i++) {
					$next = TypeCombinator::union(
						$read,
						$read->getOffsetValueType(new MixedType()),
						$read->getIterableValueType(),
					);
					if ($next->equals($read)) {
						return $read;
					}

					$read = $next;
				}

				return new MixedType();
			default:
				return new MixedType();
		}
	}

	// A parameter of a constructor of a first-party class is, in a project, what the calls of the constructor in
	// first-party code pass at its position, by its name or unpacked: `new`, `parent::__construct()` of a subclass,
	// `new static` in an ancestor. A call passing nothing there passes no object; a call the index cannot resolve hands
	// its arguments to unread code on its own.

	// A worker resolving a fact (resolvedOf()) leaves the calls to the end of the run: the parameter is a reference, the
	// declared type the key of the narrowing.

	/**
	 * @return array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}|null
	 */
	private function passedTo(string $className, int $position, Type $declared, ?string $declaredKey = null): ?array
	{
		$key = $className . "\0" . $position;
		if (array_key_exists($key, $this->passed)) {
			return $this->passed[$key] === false ? null : $this->narrowedTo($this->passed[$key], $declared);
		}

		if (!$this->project || !$this->reflectionProvider->hasClass($className)) {
			return null;
		}

		$constructor = $this->reflectionProvider->getClass($className)->getNativeReflection()->getConstructor();
		$parameter = $constructor === null ? null : ($constructor->getParameters()[$position] ?? null);
		if (
			$parameter === null
			|| $constructor->getDeclaringClass()->getName() !== $className
			|| $parameter->isVariadic()
		) {
			return null;
		}

		if ($this->local) {
			if ($this->refs === null || $declaredKey === null) {
				throw new NeedsEveryFile();
			}

			$parents = [];
			foreach ($this->reflectionProvider->getClass($className)->getParents() as $parent) {
				$parentFile = $parent->getFileName();
				if ($parentFile !== null && $this->isFirstParty($parentFile)) {
					$parents[] = strtolower($parent->getName());
				}
			}

			$this->refs[] = [$className, $position, $parameter->getName(), $declaredKey, $parents];

			return [[], []];
		}

		$this->passed[$key] = false;
		$types = [];
		$exact = [];
		foreach ($this->facts() as $index => $_) {
			foreach ($this->records($index) as $record) {
				if (!is_array($record) || $record[0]->getKind() !== ComponentAdd::HAND) {
					continue;
				}

				$add = $record[0];
				if (
					!$this->passes($add, $position, $parameter->getName())
					|| !$this->constructsClass($add, $className)
					|| !$this->runs($add)
				) {
					continue;
				}

				[$values, $classes] = $this->typeOf($add);
				$types = array_merge($types, $values);
				$exact = array_merge($exact, $classes);
			}
		}

		$this->passed[$key] = [$types, $exact];

		return $this->narrowedTo($this->passed[$key], $declared);
	}

	// What a call may pass that the parameter's declared type admits: anything else throws a TypeError.

	/**
	 * @param array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>} $values
	 * @return array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}
	 */
	private function narrowedTo(array $values, Type $declared): array
	{
		$types = [];
		foreach ($values[0] as $type) {
			$narrowed = TypeCombinator::intersect($type, $declared);
			if (!$narrowed instanceof NeverType) {
				$types[] = $narrowed;
			}
		}

		$exact = [];
		foreach ($values[1] as $class) {
			if (!$declared->isSuperTypeOf(new ObjectType($class))->no()) {
				$exact[] = $class;
			}
		}

		return [$types, $exact];
	}

	private function passes(ComponentAdd $add, int $position, string $name): bool
	{
		return $add->getPosition() === $position
			|| $add->getPosition() === ComponentAdd::UNPACKED
			|| ($add->getPosition() === ComponentAdd::NAMED && $add->getArgumentName() === $name);
	}

	// Whether a call may run the constructor the class declares.
	private function constructsClass(ComponentAdd $add, string $className): bool
	{
		$callee = $add->getCallee();
		if ($callee[0] === 'method') {
			return strtolower($callee[1]) === '__construct';
		}

		if ($callee[0] === 'static' && strtolower($callee[2]) !== '__construct') {
			return false;
		}

		if ($callee[0] !== 'new' && $callee[0] !== 'static') {
			return false;
		}

		$owner = $add->getClass();
		if (strtolower($callee[1]) === 'static') {
			return $owner !== null
				&& $this->reflectionProvider->hasClass($owner)
				&& (
					$owner === $className
					|| $this->reflectionProvider->getClass($className)->isSubclassOfClass(
						$this->reflectionProvider->getClass($owner),
					)
				);
		}

		$class = $this->className($callee[1], $owner);
		if ($class === null || !$this->reflectionProvider->hasClass($class)) {
			return false;
		}

		$constructor = $this->reflectionProvider->getClass($class)->getNativeReflection()->getConstructor();

		return $constructor !== null && $constructor->getDeclaringClass()->getName() === $className;
	}

	// `$this` of a trait is an object of a class using it, which in a project is one of the first-party classes.
	private function traitUsers(string $trait): ?Type
	{
		if (!$this->project) {
			return new MixedType();
		}

		if ($this->local) {
			throw new NeedsEveryFile();
		}

		$users = [];
		foreach ($this->hierarchy()->classes() as $className) {
			if (!$this->hierarchy()->mayUse($className, $trait) || !$this->reflectionProvider->hasClass($className)) {
				continue;
			}

			$class = $this->reflectionProvider->getClass($className);
			if (!$class->isClass()) {
				continue;
			}

			foreach ([$class, ...$class->getParents()] as $level) {
				if (isset($level->getTraits(true)[$trait])) {
					$users[] = new ObjectType($className);

					break;
				}
			}
		}

		return $users === [] ? null : TypeCombinator::union(...$users);
	}

	/**
	 * @param callable(ClassReflection): Type $map
	 */
	private function onClasses(?Type $receiver, callable $map): ?Type
	{
		if ($receiver === null) {
			return null;
		}

		$classes = TypeCombinator::removeNull($receiver)->getObjectClassNames();
		if ($classes === []) {
			return new MixedType(self::isData($receiver));
		}

		$types = [];
		foreach ($classes as $class) {
			$types[] = $this->reflectionProvider->hasClass($class)
				? $map($this->reflectionProvider->getClass($class))
				: new MixedType();
		}

		return TypeCombinator::union(...$types);
	}

	private function declaredParameterType(?string $owner, string $member, int $position): Type
	{
		if ($owner !== null) {
			if (!$this->reflectionProvider->hasClass($owner)) {
				return new MixedType();
			}

			$class = $this->reflectionProvider->getClass($owner);
			if (!$class->hasNativeMethod($member)) {
				return new MixedType();
			}

			$variant = $class->getNativeMethod($member)->getVariants()[0];
		} else {
			$name = new Name($member);
			if (!$this->reflectionProvider->hasFunction($name, null)) {
				return new MixedType();
			}

			$variant = $this->reflectionProvider->getFunction($name, null)->getVariants()[0];
		}

		$parameter = $variant->getParameters()[$position] ?? null;

		return $parameter === null ? new MixedType() : $parameter->getType();
	}

	private function propertyType(ClassReflection $class, string $property): Type
	{
		if (NetteDataGetters::readsData($class, $property)) {
			return new MixedType(true);
		}

		return $class->hasInstanceProperty($property)
			? $class->getInstanceProperty($property, new OutOfClassScope())->getReadableType()
			: new MixedType();
	}

	private function returnType(ClassReflection $class, string $method): Type
	{
		$at = strpos($method, ComponentAdd::LOOKUP_SEPARATOR);
		if ($at !== false) {
			$looked = substr($method, $at + 1);
			if ($class->is(ModelComponent::class) && $this->reflectionProvider->hasClass($looked)) {
				return new ObjectType($looked);
			}

			$method = substr($method, 0, $at);
		}

		if (NetteDataGetters::returnsData($class, $method)) {
			return new MixedType(true);
		}

		if (!$class->hasMethod($method)) {
			return new MixedType();
		}

		$type = TypeUtils::resolveLateResolvableTypes(
			$class->getMethod($method, new OutOfClassScope())->getVariants()[0]->getReturnType(),
		);

		return $type instanceof StaticType ? new ObjectType($class->getName()) : $type;
	}

	private function className(string $name, ?string $owner): ?string
	{
		$lower = strtolower($name);
		if ($lower === 'self' || $lower === 'static') {
			return $owner;
		}

		if ($lower === 'parent') {
			if ($owner === null || !$this->reflectionProvider->hasClass($owner)) {
				return null;
			}

			$parent = $this->reflectionProvider->getClass($owner)->getParentClass();

			return $parent === null ? null : $parent->getName();
		}

		return $name;
	}

	/**
	 * @param list<string> $name
	 */
	private function nameOf(array $name, ?string $owner): ?string
	{
		if (($name[0] ?? '') === 'lit') {
			return $name[1];
		}

		if (($name[0] ?? '') !== 'const') {
			return null;
		}

		$class = $this->className($name[1], $owner);
		if ($class === null || !$this->reflectionProvider->hasClass($class)) {
			return null;
		}

		$reflection = $this->reflectionProvider->getClass($class);
		if (!$reflection->hasConstant($name[2])) {
			return null;
		}

		$values = $reflection->getConstant($name[2])->getValueType()->getConstantScalarValues();

		return count($values) === 1 && (is_string($values[0]) || is_int($values[0])) ? (string) $values[0] : null;
	}

	// An add to `$this` in the constructor of the class or of an ancestor is part of the construction the tree traced.
	private function constructs(ComponentAdd $add, ClassReflection $class): bool
	{
		$owner = $add->getClass();

		return $add->getMember() === '__construct'
			&& $add->getOrigins() === [['this']]
			&& $owner !== null
			&& (
				$owner === $class->getName()
				|| (
					$this->reflectionProvider->hasClass($owner)
					&& $class->isSubclassOfClass($this->reflectionProvider->getClass($owner))
				)
			);
	}

	// PHP's own classes add no child, but a closure bound to an object runs as it, and reflection may invoke any method,
	// construct any class, write any property (a container's children among them) and reinitialise a lazy object.
	// Reading a property or describing an object runs at most the object's own hooks and magic methods.
	private static function runsCode(string $class, string $method): bool
	{
		if ($class === 'Closure') {
			return true;
		}

		if (strncmp($class, 'Reflection', 10) !== 0) {
			return false;
		}

		$method = strtolower($method);

		return in_array($method, self::REFLECTION_RUNNING, true) || strpos($method, 'lazy') !== false;
	}

	// nette/* adds nothing but through the component model's own API (ComponentAddsRuntimeParityTest), and the
	// library's own classes are models of runtimes whose bodies never run.
	private static function addsNothing(string $class): bool
	{
		return strncmp($class, 'Nette\\', 6) === 0 || strncmp($class, self::LIBRARY, strlen(self::LIBRARY)) === 0;
	}

	// The class or trait whose body a method is: a trait's method is declared by the class using it.
	private static function declarer(ReflectionMethod $method): string
	{
		$class = $method->getDeclaringClass();
		$traits = $class->getTraits();
		while ($traits !== []) {
			$trait = array_shift($traits);
			foreach ($trait->getMethods() as $candidate) {
				if (
					$candidate->getFileName() === $method->getFileName()
					&& $candidate->getStartLine() === $method->getStartLine()
					&& $candidate->getDeclaringClass()->getName() === $trait->getName()
				) {
					return $trait->getName();
				}
			}

			foreach ($trait->getTraits() as $inner) {
				$traits[] = $inner;
			}
		}

		return $class->getName();
	}

	/**
	 * @param array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>} $value
	 */
	private function mayBe(array $value, Type $object): bool
	{
		if (
			isset($value[2])
			&& !($this->local && isset($value[4]))
			&& !$this->hopsBroken($value[4] ?? [])
			&& (
				(new ObjectType(IPresenter::class))->isSuperTypeOf($object)->yes()
				|| (
					isset($value[3])
					&& (new ObjectType(ApplicationComponent::class))->isSuperTypeOf($object)->yes()
					&& (new ObjectType(FormsContainer::class))->isSuperTypeOf($object)->no()
				)
			)
		) {
			return false;
		}

		foreach ($value[0] as $type) {
			if (!$type->isSuperTypeOf($object)->no() || !$object->isSuperTypeOf($type)->no()) {
				return true;
			}
		}

		foreach ($value[1] as $class) {
			if ($object->isSuperTypeOf(new ObjectType($class))->yes()) {
				return true;
			}
		}

		return false;
	}

	private function who(ComponentAdd $add): string
	{
		$member = $add->getMember();
		$closure = substr($member, -strlen(ComponentAdd::CLOSURE)) === ComponentAdd::CLOSURE;
		if ($closure) {
			$member = substr($member, 0, -strlen(ComponentAdd::CLOSURE));
		}

		if ($add->getClass() !== null) {
			return sprintf($closure ? 'a closure in %s::%s()' : '%s::%s()', $add->getClass(), $member);
		}

		$relative = $this->relative($add->getFile());
		$where = $member === '{main}'
			? sprintf('the script %s', $relative)
			: sprintf('%s() in %s', $member, $relative);

		return $closure ? 'a closure in ' . $where : $where;
	}

	private function isFirstParty(string $file): bool
	{
		return self::under($file, $this->paths);
	}

	/**
	 * @param list<string> $paths
	 */
	private static function under(string $file, array $paths): bool
	{
		$real = realpath($file);
		if ($real === false) {
			return false;
		}

		foreach ($paths as $path) {
			if ($real === $path || strncmp($real, $path . DIRECTORY_SEPARATOR, strlen($path) + 1) === 0) {
				return true;
			}
		}

		return false;
	}

}
