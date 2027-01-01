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
use OriPhpstan\Nette\Component\Model\NamedMethods;
use OriPhpstan\Nette\Component\Tree\ChildAdds;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\Component\Tree\ComponentRemovals;
use OriPhpstan\Nette\Support\ComponentModelPackages;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Support\FileReplacement;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\PackageType;
use OriPhpstan\Trace\Support\TestCode;
use OriPhpstan\Trace\VendorBoundary;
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
use function array_intersect;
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
 * Whether first-party code can add a child of a name to an object of a class after its constructor, with the reasons
 * and everything it matched.
 *
 * @phpstan-type Accepts true|array{bool, list<string>|bool|null}|null
 * @phpstan-type Parameters list<array{string, bool, bool, list<string>|bool|null}>
 * @phpstan-type MethodSummary list<array{string, Parameters|null}>
 * @phpstan-type Value array{0: bool, 1: list<string>, 2: list<string>, 3?: true, 4?: true, 5?: list<string>}
 * @phpstan-type Passed array{string, list<string>}
 * @phpstan-type Passes array{'=', string, array<int, array<string, Value|null>>}|array{'static', string}|array{'any'}
 * @phpstan-type Ref array{string, int, string, string, list<string>}
 * @phpstan-type FedParameter array{0: string, 1: int, 2: list<string>|null, 3?: true, 4?: true, 5?: bool}
 * @phpstan-type PassedOn array{list<FedParameter>, list<array{string, Accepts}>|null, bool}
 * @phpstan-type Resolved array{bool, list<string>, list<string>, string|null, bool, list<array{string, Accepts}>|null, string|false|null, list<Ref>, Passes|null, bool, bool, 11?: true, 12?: true, 13?: list<string>, 14?: true, 15?: non-empty-list<FedParameter>, 16?: PassedOn}
 * @phpstan-type PendingProfile array{Profile, bool, list<string>, array<string, MethodSummary>}
 * @phpstan-type SubclassProfile array{list<string>, list<string>, list<string>}
 * @phpstan-type FluentOverrides array{list<string>, list<string>}
 * @phpstan-type FileFacts array{string, string|null, array<int, array{ComponentAdd, array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}|null, 2?: Resolved}|string>, list<list<list<string>>>|null, list<Resolved|null>|null}
 * @phpstan-import-type Profile from ClassProfiles
 * @phpstan-import-type AddData from ComponentAdd
 * @phpstan-import-type PropertyWrite from ComponentAddExtractor
 * @phpstan-import-type Argument from ComponentRemovals
 * @phpstan-import-type Declaration from DeclaredHierarchy
 */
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

	/** Receiver of a static call on a class an expression names (`$grid::create()`). */
	public const CLASS_RECEIVER = 'a static call on a class the analysis cannot type';

	private AddFacts $source;

	private ComponentChildren $children;

	private ReflectionProvider $reflectionProvider;

	private VendorBoundary $boundary;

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

	/** @var array<string, array{list<FedParameter>, list<array{string, list<ParameterReflection>}>|null, bool}|null> */
	private array $passedOn = [];

	/** @var array<int, list<ComponentAdd>> the calls of methods and functions of each file no worker analysed */
	private array $hands = [];

	private FileReplacement $replacement;

	/**
	 * @param list<string> $firstPartyPaths
	 */
	public function __construct(
		AddFacts $index,
		ComponentChildren $children,
		ReflectionProvider $reflectionProvider,
		PackageType $packageType,
		array $firstPartyPaths,
		string $projectRoot,
		ComponentModelPackages $packages,
		TestCode $testCode,
		Parser $parser,
		?OpenQuestions $questions = null,
		?Finality $finality = null,
		?FileReplacement $replacement = null
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
		$this->questions = $questions;
		$this->finality = $finality;
		$this->parser = $parser;
		$this->project = $packageType->get() === PackageType::PROJECT;
		$this->packages = $packages;
		$this->testCode = $testCode;
		$this->source = $index;
		$this->children = $children;
		$this->reflectionProvider = $reflectionProvider;
		$this->boundary = VendorBoundary::ofPaths($firstPartyPaths);
		$this->root = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR;
		$this->implementations = new MethodImplementations($packages, $this->boundary);
		$this->statistics = new JudgementStatistics();
	}

	public function statistics(): JudgementStatistics
	{
		return $this->statistics;
	}

	/**
	 * The same judgement over other facts, none of this one's answers kept.
	 *
	 * @param (callable(): void)|null $beforeReflection called before the judgement first reflects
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
		$adds->passedOn = [];
		$adds->hands = [];

		return $adds;
	}

	/** The judgement a worker makes of its own file's facts, which knows no other file. */
	public function local(): self
	{
		$adds = $this->withFacts($this->source);
		$adds->local = true;

		return $adds;
	}

	/**
	 * Whether a fact may give a reason for an object of any class, or a value to a constructor's parameter
	 * (passedTo()), judged without the facts and declarations of other files.
	 *
	 * @param bool $widening whether a site whose receiver may be `mixed` of a component may widen what a call runs
	 */
	public function mayGiveReason(ComponentAdd $add, bool $widening): bool
	{
		$any = new ObjectWithoutClassType();
		try {
			if ($add->getKind() === ComponentAdd::ADD) {
				return $this->writesComponent($add)
					&& ($this->mayBe($this->typeOf($add), $any) || $this->fedsOf($add) !== []);
			}

			if ($this->passedOn($add) !== null) {
				return true;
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

	/** Whether no code the call runs may take an object at the position (handedTo()). */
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

	/**
	 * Whether a constructor's call may run the constructor of a class whose facts the run reads (constructsClass()).
	 */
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

		return $file !== false && $this->isFirstParty($file);
	}

	/**
	 * What the end of the run needs of a fact to judge it without reflection.
	 *
	 * @param array<string, Profile> $profiles filled with the profiles of the classes named
	 * @return Resolved whether the value may be any object, the classes it may be an object of or of a subclass, those
	 *   it is exactly, an add's name and whether it constructs `$this`, a hand's callees with what the parameter at the
	 *   position takes (null where no worker can type the receiver), the name a form constructor's call spells (false
	 *   where it calls none), the constructors' parameters the value feeds, what a constructor's call passes
	 *   (passedTo()), and whether the value is not known here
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

		$passedOn = $this->passedOn($add);
		if ($passedOn !== null) {
			$taking = $passedOn[1] === null ? null : [];
			foreach ($passedOn[1] ?? [] as [$target, $parameters]) {
				$taking[] = [
					$target,
					self::takesUntyped($parameters, $add, true)
						? true
						: self::selected($this->parameterSummary($parameters, null, $profiles), $add),
				];
			}

			$resolved[16] = [$passedOn[0], $taking, $passedOn[2]];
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

	/**
	 * A value as the end of the run reads it.
	 *
	 * @param array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>} $value
	 * @param array<string, Profile> $profiles filled with the profiles of the classes named
	 * @return Value|null null where ClassProfiles cannot describe it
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

	/**
	 * What a constructor's call passes to the constructor it runs (constructsClass()): for each parameter and each type
	 * it declares, the value narrowed to it (narrowedTo()).
	 *
	 * @param array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}|null $value
	 * @param array<string, Profile> $profiles
	 * @return Passes|null only that for `new static` and a call of `__construct()` on an object, which may run the
	 *   constructor of other classes; null where it runs no constructor of a first-party class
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

	/**
	 * The origins AddContext::typeOrigins() reads from the declared type of a constructor's parameter.
	 *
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

	/**
	 * What a first-party class using a first-party trait makes of the trait's facts whose resolution `$this` decides:
	 * each resolved with `$this` an object of the class, unless its parent uses the trait.
	 *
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

	/**
	 * A fact of a trait whose value or callees `$this` decides, joined over the classes using the trait; none where
	 * nothing uses the trait.
	 *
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
		$passedOn = null;
		foreach ($this->source->traitResolutionsOf($add->getFile(), self::factKey($add)) as $user) {
			$value[0] = $value[0] || $user[0];
			$value[1] = self::merged($value[1], $user[1]);
			$value[2] = self::merged($value[2], $user[2]);
			$value[3] = self::merged($value[3], $user[7]);
			$value[4] = $value[4] || $user[9];
			$targets = $targets === null || $user[5] === null ? null : self::merged($targets, $user[5]);
			if (isset($user[16])) {
				$passedOn ??= [[], [], false];
				$passedOn[0] = self::merged($passedOn[0], $user[16][0]);
				$passedOn[1] = $passedOn[1] === null || $user[16][1] === null
					? null
					: self::merged($passedOn[1], $user[16][1]);
				$passedOn[2] = $passedOn[2] || $user[16][2];
			}
		}

		$joined = $resolved;
		if ($resolved[9]) {
			[$joined[0], $joined[1], $joined[2], $joined[7], $joined[9]] = $value;
		}

		if ($resolved[5] === null) {
			$joined[5] = $targets;
		}

		$own = $resolved[16] ?? null;
		if ($own !== null && $own[1] !== null) {
			$passedOn = $passedOn === null ? $own : [
				self::merged($own[0], $passedOn[0]),
				$passedOn[1] === null ? null : self::merged($own[1], $passedOn[1]),
				$own[2] || $passedOn[2],
			];
		}

		unset($joined[16]);
		if ($passedOn !== null) {
			$joined[16] = $passedOn;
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

	/**
	 * Whether no pending read, which is only on a container, can take a fact as a reason; a constructor's call is kept
	 * for the parameters it passes (passedTo()).
	 *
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
			|| isset($resolved[16])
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

	/**
	 * What a call of a method of a class runs (methodOf()), its parameters described for a judgement without
	 * reflection; an anonymous class as methodOf() answers it there.
	 *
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

	/**
	 * What a judgement of a pending read of a container needs of it: its profile, whether it is known, the ancestors
	 * and traits outside first-party code and nette/* (collect()), and what each of its methods runs.
	 *
	 * @return PendingProfile|null null for a class that is no container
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

	/**
	 * The methods of a first-party class only a call the analysis sees can enter (Instances): none the framework, an
	 * ancestor outside first-party code or another package may call.
	 *
	 * @return array{list<string>, list<string>}|null the methods and the class with its ancestors, lowercase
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

	/**
	 * The classes a marker's receiver may be an object of.
	 *
	 * @param list<list<string>> $origins
	 * @return array{list<string>, list<string>}|null the classes and those with their ancestors, lowercase; null where
	 *   it may be any object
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

	/**
	 * What a subclass reason needs of a first-party class that may be a subclass of a container (subclassReasons()).
	 *
	 * @return SubclassProfile|null its ancestors, its factories, and which of DeclaredHierarchy::READING it overrides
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
		foreach (NamedMethods::startingWith($native, 'createComponent') as $method) {
			$factories[] = $method->getName();
		}

		return [
			ClassProfiles::of($this->reflectionProvider, $className)[2],
			$factories,
			DeclaredHierarchy::overriddenReading($class),
		];
	}

	/**
	 * @param list<ParameterReflection> $parameters
	 * @param array<string, Profile> $profiles
	 * @return Parameters each parameter's name, whether it is variadic, whether it may take an object, and the classes
	 *   it may take an object of (null where ClassProfiles cannot describe its type), or for a class given whether it
	 *   may take an object of that class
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

	/**
	 * The parameter a fact's argument is passed to (accepts()).
	 *
	 * @param Parameters $parameters
	 * @return true|array{bool, list<string>|bool|null} true where there is none, which takes anything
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
			$answer = $this->answer($this->canonical($instanceClass), substr($name, $at + 1), $instance, $created);
			foreach ($answer[0] as $reason) {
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

	/** Whether the method holding a fact may run (Instances::happens()). */
	private function runs(ComponentAdd $add): bool
	{
		return $this->instances()->happens($add);
	}

	private function instances(): Instances
	{
		return $this->instances ??= $this->source->instances();
	}

	/**
	 * Whether a fact gives no reason for the object asked about: its method never runs, or, for the child at a path of
	 * an object of a root class, it may act only on other objects.
	 *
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

	/**
	 * Every reason with the site it was found at, a reason text once unless a limit is given; the facts are read until
	 * the limit of distinct reasons is reached.
	 *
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
						continue; // @codeCoverageIgnore a string record always decodes to one fact
					}
				}

				[$add, $value] = $record;
				if ($this->actsElsewhere($add, $instance) || ($strict && $this->childOwn($add, $className))) {
					continue;
				}

				$reason = $add->getKind() === ComponentAdd::ADD
					? $this->addReason($index, $at, $add, $value, $class, $object, $name, $any)
					: ($this->handReason($index, $at, $add, $value, $object, $name, $any)
						?? $this->passedOnReason($index, $at, $add, $object));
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

	/**
	 * collect() over what the workers resolved, reading only the facts whose value may be an object of the class
	 * (candidatesOf()); a fact or a file no worker resolved is judged by reflection.
	 *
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

				foreach ($subclass[2] as $method) {
					$subclassReasons[] = sprintf('the subclass %s overrides %s()', $subclassName, $method);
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
					continue; // @codeCoverageIgnore a string record always decodes to one fact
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
					: ($this->handReason($index, $at, $add, $record[1], $object, $name, $any)
						?? $this->passedOnReason($index, $at, $add, $object));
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

	/**
	 * The reason a fact its worker resolved gives.
	 *
	 * @param array{ComponentAdd, array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}|null, 2?: Resolved} $record
	 * @param PendingProfile $pending
	 * @return string|false|null false where it is judged by reflection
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
				: ($this->resolvedHandReason($index, $at, $add, $resolved, $className, $pending[0], $pending[3], $name)
					?? $this->resolvedPassedOnReason($index, $at, $add, $resolved, $className, $pending[0]));
		} catch (NeedsReflection $e) {
			return false;
		}

		$this->statistics->resolved++;

		return $reason;
	}

	/**
	 * A class reflected for a judgement at the end of the run, the judgement told first (withFacts()); null where it is
	 * not known.
	 */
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

	/**
	 * The facts a judgement of a class reads, in their order: every fact no worker resolved, every fact whose value may
	 * be any object, and those naming a class that may be related to the class.
	 *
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
					if (isset($resolved[15]) || isset($resolved[16])) {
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

	/**
	 * The classes the typed sites of a fact allow it for: a site allows a class only where the type of its receiver (an
	 * add's `r`) or of its handed value (a hand's `a`) may be an object of it.
	 *
	 * @return list<string>|null null where a site is not typed so
	 */
	private function siteAtoms(int $index, int $at): ?array
	{
		$sites = $this->sitesAt($index, $at);
		if ($sites === null || $sites === []) {
			return null; // @codeCoverageIgnore facts of a worker-resolved file always carry their sites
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
	 * passedOnReason() over what the workers resolved.
	 *
	 * @param Resolved $resolved
	 * @param Profile $profile
	 */
	private function resolvedPassedOnReason(
		int $index,
		int $at,
		ComponentAdd $add,
		array $resolved,
		string $className,
		array $profile
	): ?string
	{
		if (!isset($resolved[16])) {
			return null;
		}

		[$feds, $targets, $constructed] = $resolved[16];
		$collections = $this->passesCollectionsOnly(
			$index,
			$at,
			$add,
			fn (array $classes): bool => $this->resolvedTypedMayBe($classes, $className, $profile),
		);
		if ($collections === null) {
			return null;
		}

		$given = $constructed && !$collections && $this->resolvedMayBe($resolved, $className, $profile)
			? ''
			: $this->resolvedFedGiven(self::fedCollections($feds, $collections), $className, $profile);
		if ($given === null) {
			return null;
		}

		if ($targets === null) {
			throw new NeedsReflection();
		}

		foreach ($targets as [$target, $accepts]) {
			if (!is_array($accepts) || ($accepts[0] && $this->acceptsClass($accepts[1], $className, $profile))) {
				return $this->passesOn($add, $target) . $given;
			}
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

	/**
	 * passedTo() over what the workers resolved, each value narrowed by its worker to the type the parameter declares;
	 * what no worker could narrow is judged by reflection.
	 *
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
					throw new NeedsReflection(); // @codeCoverageIgnore a worker resolves every fact it keeps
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
			throw new NeedsReflection(); // @codeCoverageIgnore the worker producing a fact profiles its classes
		}

		return $profile;
	}

	/**
	 * Whether the classes PHPStan types a call's receiver as decide what the call runs: where the syntax cannot type
	 * the receiver, or types it as a class not declaring the method.
	 *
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
			return true; // @codeCoverageIgnore facts of a worker-resolved file always carry their sites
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
			return [$callees]; // @codeCoverageIgnore facts of a worker-resolved file always carry their sites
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
							throw new NeedsReflection(); // @codeCoverageIgnore a typed site's classes have their methods summarised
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

	/**
	 * The facts of each file in the order of its path, a file decoded when a judgement first reaches it; a fact that
	 * can be no reason for any object is dropped once that is known.
	 *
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
					&& in_array($data[5][0] ?? '', ['method', 'static', 'func', 'new'], true)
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

	/**
	 * The value a fact resolving the name rests on (Finality::aliasDependency()).
	 *
	 * @return array{string, string}|null null without the index
	 */
	public function aliasDependency(string $className): ?array
	{
		return $this->finality === null ? null : $this->finality->aliasDependency($className);
	}

	/**
	 * The declarations of the file that may run (none under `if (false)` or after a top-level `return`), as
	 * Finality::declaredIn() reads them; all where the index did not read the file.
	 *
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

	/** The class a name stands for: an alias of the scanned code is its original (Finality::canonicalName()). */
	private function canonical(string $className): string
	{
		return $this->finality === null ? $className : $this->finality->canonicalName($className);
	}

	private function hierarchy(): DeclaredHierarchy
	{
		if ($this->local) {
			throw new NeedsEveryFile(); // @codeCoverageIgnore the local answers reach no hierarchy question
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

	/**
	 * The declarations that count, and the names only declarations that do not count declare; one in test code counts
	 * only where the class hierarchy counts test doubles (ChildExistence::openness()).
	 *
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

	/**
	 * Whether a class is read strictly, only what it or its parents define holding a child: a concrete class in an open
	 * project.
	 */
	private function strict(string $className): bool
	{
		if ($this->project || !$this->reflectionProvider->hasClass($className)) {
			return false;
		}

		$class = $this->reflectionProvider->getClass($className);

		return !$class->isAbstract() && !$class->isInterface();
	}

	/**
	 * Whether an add is one a subclass's own body makes to its own object (`$this->addComponent()` in a strict
	 * subclass).
	 */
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

	/**
	 * childOwn() from the ancestors the workers resolved of the first-party classes, by reflection where none did.
	 *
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

		foreach (DeclaredHierarchy::overriddenReading($this->reflectionProvider->getClass($subclassName)) as $method) {
			$reasons[] = sprintf('the subclass %s overrides %s()', $subclassName, $method);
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
			: $this->fedGiven($this->fedsOf($add), $object);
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

	/** Whether an add is an `add*()` call, which adds only where its receiver is a form container. */
	private static function addsToForm(ComponentAdd $add): bool
	{
		return ($add->getCallee()[0] ?? null) === ComponentAdd::FORMS_ADD;
	}

	/**
	 * Whether an add writes a component: what a `new` creates is one only where one of the classes is, a class the
	 * analysis does not know and `new static` may be.
	 */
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

	/**
	 * The reason a hand gives, dropped where it reaches no code that may take an object there.
	 *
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
			if ($this->passedOn($add) === null) {
				unset($this->facts[$index][2][$at]);
			}

			return null;
		}

		$given = $this->mayBe($this->valueOf($index, $at, $add, $value, $any), $object)
			? ''
			: $this->fedGiven($this->fedsOf($add), $object);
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

		if (!$open && !$constructs && $complete && $this->passedOn($add) === null) {
			unset($this->facts[$index][2][$at]);
		}

		return null;
	}

	/**
	 * The reason a call passing an untyped parameter on gives an object the parameter is given: what the code it is
	 * passed on to does with it is not followed.
	 */
	private function passedOnReason(int $index, int $at, ComponentAdd $add, ObjectType $object): ?string
	{
		$passedOn = $this->passedOn($add);
		if ($passedOn === null) {
			return null;
		}

		[$feds, $targets, $constructed] = $passedOn;
		$collections = $this->passesCollectionsOnly(
			$index,
			$at,
			$add,
			fn (array $classes): bool => $this->mayBeAny($classes, $object),
		);
		if ($collections === null) {
			return null;
		}

		$given = $constructed && !$collections && $this->mayBe($this->typeOf($add), $object)
			? ''
			: $this->fedGiven(self::fedCollections($feds, $collections), $object);
		if ($given === null) {
			return null;
		}

		foreach ($targets ?? [] as [$target, $parameters]) {
			if (self::takesUntyped($parameters, $add, true) || $this->accepts($parameters, $add, $object)) {
				return $this->passesOn($add, $target) . $given;
			}
		}

		return null;
	}

	private function passesOn(ComponentAdd $add, string $target): string
	{
		return sprintf('%s passes it on to %s, which the analysis does not follow', $this->who($add), $target);
	}

	/**
	 * Whether the types PHPStan gives the values a call passes on leave only collections. A value of a known class is
	 * what the call gives a method (ComponentArgumentCollector); a constructor's facts read the call itself.
	 *
	 * @param callable(list<string>): bool $mayBe
	 * @return bool|null null where they leave nothing
	 */
	private function passesCollectionsOnly(int $index, int $at, ComponentAdd $add, callable $mayBe): ?bool
	{
		$sites = $this->sitesAt($index, $at);
		if ($sites === null || $sites === [] || ($add->getOrigins()[0][0] ?? '') === 'arr') {
			return false;
		}

		$collections = null;
		foreach ($sites as $site) {
			$classes = null;
			foreach ($site as $key) {
				if ($key[0] === 'a') {
					$classes = $this->source->typeAt($add->getFile(), substr($key, 1))[0] ?? null;
				}
			}

			if (!is_array($classes)) {
				return false;
			}

			if ($classes === []) {
				$collections = true;
			} elseif (self::callsConstructor($add) && $mayBe($classes)) {
				return false;
			}
		}

		return $collections;
	}

	/**
	 * @param list<FedParameter> $feds
	 * @return list<FedParameter>
	 */
	private static function fedCollections(array $feds, bool $collections): array
	{
		if (!$collections) {
			return $feds;
		}

		$ofCollections = [];
		foreach ($feds as $fed) {
			$fed[5] = false;
			$ofCollections[] = $fed;
		}

		return $ofCollections;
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
				// A receiver of no type is the class only where the class has the method: the call is one of its own
				// method.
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

	/**
	 * The sites a fact was read at, typed: a site whose type PHPStan knows counts only where it may be of the class (a
	 * receiver; a handed value) and may be a component (a written value).
	 *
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

	/**
	 * The code each typed site of a hand may reach, complete where no site was left out for the class.
	 *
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

	/**
	 * Whether an untyped value may be a container: what a call or an element of a component gives, anything of a
	 * component class's body the syntax cannot follow, a property its writes prove one.
	 *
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
				|| (($inner[0] === 'property' || $inner[0] === 'prop') && self::hasUnknownItems($type))
				? $this->componentContext($inner, $add, $elements || ($kind !== 'call' && $kind !== 'prop'))
				: (new ObjectType(IComponent::class))->isSuperTypeOf(TypeCombinator::removeNull($type))->yes();
		}

		if ($kind === 'untyped') {
			return $this->untypedEvidence($origin[1] ?? '*', $add);
		}

		if ($kind === 'param' && !$this->project && array_slice($origin, 2) === ['unknown']) {
			return true;
		}

		$owner = $add->getClass();

		return $owner !== null
			&& $this->reflectionProvider->hasClass($owner)
			&& $this->reflectionProvider->getClass($owner)->is(IComponent::class);
	}

	/** Whether the body of an untyped parameter shows component evidence, or the syntax could not tell. */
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

	/**
	 * The untyped parameters of a method or a function (not of a closure) the value of a fact is, or is read from,
	 * where its body shows no component evidence.
	 *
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

	/**
	 * The untyped parameters an origin reads, with how deep: one of the fact's method or function, or of a method
	 * writing an untyped property the origin reads (propertyParameters()).
	 *
	 * @param list<string> $origin
	 * @param bool $passedOn whether the value is passed on (passedOn()): component evidence then proves nothing of it,
	 *   and a constructor's parameter counts too
	 * @return list<FedParameter>
	 */
	private function fedOf(array $origin, ComponentAdd $add, bool $passedOn = false): array
	{
		$levels = 0;
		$at = 0;
		$parameters = [];
		while (true) {
			$kind = $origin[$at] ?? '';
			if (($kind === 'property' || $kind === 'prop') && $parameters === []) {
				try {
					$receiver = $kind === 'property'
						? ($add->getClass() === null ? null : new ObjectType($add->getClass()))
						: $this->typeOfOrigin(array_slice($origin, $at + 2), $add->getClass(), 0);
					$classes = $receiver === null ? [] : TypeCombinator::removeNull($receiver)->getObjectClassNames();
					foreach ($classes === [] ? [] : $this->propertyParameters($classes, $origin[$at + 1]) as $written) {
						$parameters[] = [$written[0], $written[1], $written[2], $levels];
					}
				} catch (NeedsEveryFile $e) {
					// What the receiver is does not matter to the parameter it is read from.
					if (!$passedOn) {
						throw $e;
					}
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
			&& ($passedOn || !$this->untypedEvidence($origin[$at + 1], $add))
		) {
			$parameters[] = [$add->getClass(), $origin[$at + 2], (int) $origin[$at + 3], $levels];
		} elseif (
			($passedOn || $levels > 0)
			&& ($origin[$at] ?? '') === 'param'
			&& array_slice($origin, $at + 2) === ['unknown']
		) {
			$parameters[] = [$add->getClass(), '__construct', (int) $origin[$at + 1], $levels];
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

			if ($passedOn) {
				$fed[5] = true;
			}

			$feds[] = $fed;
		}

		return $feds;
	}

	/**
	 * The untyped parameters a call passes on, or what it reads from them, but an object a constructor passes on to
	 * another one, which is followed (passedTo()).
	 *
	 * @return array{list<FedParameter>, list<array{string, list<ParameterReflection>}>|null, bool}|null the parameters,
	 *   the code they are passed on to (null where it needs every file) and whether one is a constructor's, whose value
	 *   its calls give (typeOf())
	 */
	private function passedOn(ComponentAdd $add): ?array
	{
		$key = $this->traitUser . "\2" . serialize($add->toArray());
		if (array_key_exists($key, $this->passedOn)) {
			return $this->passedOn[$key];
		}

		$this->passedOn[$key] = null;
		$origins = [];
		$constructed = false;
		foreach ($add->getOrigins() as $origin) {
			$ofConstructor = array_slice($origin, -3, 1) === ['param'];
			$followed = $ofConstructor
				&& self::callsConstructor($add)
				&& $origin[0] !== 'arr'
				&& $add->getPosition() !== ComponentAdd::HELD;
			if ($ofConstructor || array_intersect(['untyped', 'property', 'prop'], $origin) !== []) {
				$origins[] = [$origin, $followed];
				$constructed = $constructed || ($ofConstructor && !$followed);
			}
		}

		if ($origins === []) {
			return null;
		}

		// Asked first: most calls take no untyped value, while the origins may read the writes of a property.
		try {
			$code = $this->passedOnTo($add);
		} catch (NeedsEveryFile $e) {
			$code = null;
		}

		if ($code === []) {
			return null;
		}

		$feds = [];
		foreach ($origins as [$origin, $followed]) {
			// The items of a collection are not followed as an object is.
			foreach (self::fedCollections($this->passedOnOf($origin, $add), $followed) as $fed) {
				if (!in_array($fed, $feds, true)) {
					$feds[] = $fed;
				}
			}
		}

		if ($feds === []) {
			return null;
		}

		$targets = $code === null ? null : [];
		foreach ($code ?? [] as [$target, $parameters, $method, $declaring]) {
			if (!self::passesToItself($add, $feds, $method, $declaring)) {
				$targets[] = [$target, $parameters];
			}
		}

		return $this->passedOn[$key] = $targets === [] ? null : [$feds, $targets, $constructed];
	}

	/**
	 * @param list<string> $origin
	 * @return list<FedParameter>
	 */
	private function passedOnOf(array $origin, ComponentAdd $add): array
	{
		return $this->fedOf(($origin[0] ?? '') === 'arr' ? array_slice($origin, 1) : $origin, $add, true);
	}

	/**
	 * The first-party code a call may pass an untyped value on to.
	 *
	 * @return list<array{string, list<ParameterReflection>, string, string|null}> the code, its parameters, its
	 *   lowercase name and the class declaring it
	 */
	private function passedOnTo(ComponentAdd $add): array
	{
		$callee = $add->getCallee();
		$kind = $callee[0] ?? '';
		$method = $kind === 'method' ? $callee[1] : ($kind === 'static' ? $callee[2] : '__construct');
		if ($kind === 'func') {
			return $this->passedOnToFunction($add, $callee[1]);
		}

		if ($kind === 'method' && ($callee[2] ?? '') !== 'class') {
			$receiver = $this->typeOfOrigin(array_slice($callee, 2), $add->getClass(), 0);
			$classes = $receiver === null ? [] : $receiver->getObjectClassNames();
		} else {
			$class = $kind === 'new' || $kind === 'static' ? $this->className($callee[1], $add->getClass()) : null;
			$classes = $class === null ? [] : [$class];
		}

		$targets = [];
		foreach ($classes as $className) {
			if (!$this->reflectionProvider->hasClass($className)) {
				continue;
			}

			$class = $this->reflectionProvider->getClass($className);
			if (!$class->hasNativeMethod($method)) {
				continue;
			}

			$native = $class->getNativeReflection()->getMethod($method);
			$file = $native->getFileName();
			if ($file === false || !$this->isFirstParty($file)) {
				continue;
			}

			$parameters = $class->getNativeMethod($method)->getVariants()[0]->getParameters();
			$declaring = self::declarer($native);
			if (
				self::addsNothing($declaring)
				|| (!self::callsConstructor($add) && !self::takesUntyped($parameters, $add))
			) {
				continue;
			}

			$targets[] = [
				sprintf('%s::%s()', $declaring, $native->getName()),
				$parameters,
				strtolower($method),
				$declaring,
			];
		}

		return $targets;
	}

	/**
	 * @return list<array{string, list<ParameterReflection>, string, null}> as passedOnTo()
	 */
	private function passedOnToFunction(ComponentAdd $add, string $name): array
	{
		foreach ([$name, substr($name, (int) strrpos('\\' . $name, '\\'))] as $candidate) {
			$node = new Name($candidate);
			if (!$this->reflectionProvider->hasFunction($node, null)) {
				continue;
			}

			$function = $this->reflectionProvider->getFunction($node, null);
			$file = $function->getFileName();
			$parameters = $function->getVariants()[0]->getParameters();

			return $file === null
				|| !$this->isFirstParty($file)
				|| !self::takesUntyped($parameters, $add)
				? []
				: [[$function->getName() . '()', $parameters, strtolower($function->getName()), null]];
		}

		return [];
	}

	/**
	 * Whether the type of a parameter says nothing of what it, or an item of the collection it is, may be.
	 *
	 * @param bool $collection only where it is a collection
	 */
	private static function isUntyped(Type $type, bool $collection): bool
	{
		$type = TypeCombinator::removeNull($type);
		if (!$type instanceof MixedType && $type->isIterable()->yes() && !$type->isObject()->yes()) {
			$type = $type->getIterableValueType();
		} elseif ($collection) {
			return false;
		}

		return $type instanceof MixedType && !self::isData($type);
	}

	/**
	 * Whether a parameter that may take the handed value is untyped.
	 *
	 * @param list<ParameterReflection> $parameters
	 * @param bool $collection only where it is a collection of untyped items
	 */
	private static function takesUntyped(array $parameters, ComponentAdd $add, bool $collection = false): bool
	{
		foreach ($parameters as $position => $parameter) {
			if (
				self::isUntyped($parameter->getType(), $collection)
				&& (
					$add->getPosition() === $position
					|| $add->getPosition() === ComponentAdd::UNPACKED
					|| $add->getPosition() === ComponentAdd::HELD
					|| ($add->getPosition() > $position && $parameter->isVariadic())
					|| ($add->getPosition() === ComponentAdd::NAMED && $add->getArgumentName() === $parameter->getName())
				)
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether every parameter passed on is the one the call gives, itself: a recursion.
	 *
	 * @param list<FedParameter> $feds
	 */
	private static function passesToItself(ComponentAdd $add, array $feds, string $callee, ?string $declaring): bool
	{
		if (
			($add->getOrigins()[0][0] ?? '') === 'arr'
			|| strtolower((string) $add->getClass()) !== strtolower((string) $declaring)
		) {
			return false;
		}

		foreach ($feds as $fed) {
			if (isset($fed[3]) || isset($fed[4]) || $fed[0] !== $callee || $fed[1] !== $add->getPosition()) {
				return false;
			}
		}

		return true;
	}

	/**
	 * What the calls give the untyped parameters a fact's value is (fedsOf(), passedOn()), judged by reflection.
	 *
	 * @param list<FedParameter> $feds
	 * @return string|null the words naming the first call that may give an object of the class, null where none may
	 */
	private function fedGiven(array $feds, ObjectType $object): ?string
	{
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
						if (!isset($fed[3]) && !isset($fed[4]) && !isset($fed[5])) {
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
								|| ((isset($fed[4]) || isset($fed[5])) && ComponentTypes::mayContainComponent(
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
						if (!$part instanceof NeverType && ($fed[5] ?? true)) {
							$given = isset($fed[4]) || isset($fed[3]) ? $component : $part;
							if ($this->mayBe([[$given], []], $object)) {
								return $this->given(false, $file);
							}
						}

						if (
							(!isset($fed[3]) && !isset($fed[4]) && !isset($fed[5]))
							|| $type->isIterable()->no()
						) {
							continue;
						}

						$elements = $type->getIterableValueType();
						if (
							(isset($fed[4]) && ComponentTypes::mayContainComponent($type, $this->reflectionProvider))
							|| (isset($fed[5]) && ComponentTypes::mayContainComponent(
								$elements,
								$this->reflectionProvider,
							))
						) {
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

	/**
	 * fedGiven() over what the workers resolved, every file's calls collected; a file no worker analysed is judged by
	 * reflection.
	 *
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

	/**
	 * Whether a call of a file no worker analysed may run the method or the function declaring the parameter at its
	 * position: by its name, on a receiver that may be of a class resolving the method to an ancestor.
	 *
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

		if ($callee[0] === 'new') {
			return $fed[0] === '__construct'
				&& $this->declaredBy($this->className($callee[1], $hand->getClass()), '__construct', $fed[2]);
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
		$file = $this->replacement->toProject($file);
		$relative = strncmp($file, $this->root, strlen($this->root)) === 0 ? substr($file, strlen($this->root)) : $file;

		return str_replace('\\', '/', $relative);
	}

	/**
	 * Whether the declared types of the fact's own method or function, PHPDoc included, show a component, its return
	 * only where it counts.
	 */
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

	/**
	 * What the value of a fact may be, kept with the fact; a fact whose value cannot be an object is dropped.
	 *
	 * @param array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}|null $value
	 * @return array{0: list<Type>, 1: list<string>, 2?: true, 3?: true, 4?: list<string>}
	 */
	private function valueOf(int $index, int $at, ComponentAdd $add, ?array $value, Type $any): array
	{
		if ($value === null) {
			$value = $this->typeOf($add);
			if ($this->mayBe($value, $any) || $this->fedsOf($add) !== [] || $this->passedOn($add) !== null) {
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

	/**
	 * Whether a type is declared `mixed` explicitly, natively or by PHPDoc: data, never a container; a missing type and
	 * a template type are not.
	 */
	public static function isData(Type $type): bool
	{
		return $type instanceof MixedType && !$type instanceof TemplateType && $type->isExplicitMixed();
	}

	/**
	 * Whether the call's receiver was typed as a class not declaring the method, whose implementations callees() names:
	 * the classes PHPStan types a site as decide among them.
	 */
	private function decides(ComponentAdd $add): bool
	{
		$key = $this->traitUser . "\2" . $add->getClass() . "\0" . implode("\1", $add->getCallee());

		return isset($this->implemented[$key]);
	}

	/**
	 * The code a call may run that the index does not read, with its parameters where they are known: a vendor body
	 * outside nette/*, a call the index cannot resolve, and nette/application's form constructor.
	 *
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

	/**
	 * The implementations of a method the receiver's type declares neither natively nor by `__call()`: the methods of
	 * the subtypes declaring it or using a trait that does.
	 *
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

	/**
	 * What the value of a site may be: the declared types it may have, and the classes a `new` creates exactly.
	 *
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
			&& (
				!$type instanceof MixedType
				|| $this->componentContext($origin, $add)
				|| ($add->getPosition() === ComponentAdd::UNPACKED && $this->itemsOfComponent(
					$origin,
					$add->getClass(),
				))
			)
		) {
			$types[] = $type;
		}
	}

	/**
	 * Whether the origin is the items of an array a component gives by a method or a property.
	 *
	 * @param list<string> $origin
	 */
	private function itemsOfComponent(array $origin, ?string $owner): bool
	{
		$kind = $origin[1] ?? '';
		if (($origin[0] ?? '') !== 'iter' || ($kind !== 'property' && $kind !== 'prop' && $kind !== 'call')) {
			return false;
		}

		$receiver = $kind === 'property'
			? ($owner === null ? null : new ObjectType($owner))
			: $this->typeOfOrigin(array_slice($origin, 3), $owner, 0);

		return $receiver !== null
			&& (new ObjectType(IComponent::class))->isSuperTypeOf(TypeCombinator::removeNull($receiver))->yes();
	}

	/**
	 * Whether a variable of these origins PHPStan types as `mixed` with no declaration may be a container, by the rules
	 * a site of a fact follows (typeOfOne()).
	 *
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

	/**
	 * The untyped parameters a variable of these origins is, or is read from, where its body shows no component
	 * (fedsOf()), for the removals.
	 *
	 * @param list<list<string>> $origins
	 * @return list<FedParameter>
	 */
	public function fedsOfOrigins(?string $class, string $member, array $origins): array
	{
		try {
			return $this->fedsOf(
				ComponentAdd::fromArray('', [ComponentAdd::ADD, $class, $member, $origins, [], [], 0, [], null, []]),
			);
		} catch (NeedsEveryFile $e) { // @codeCoverageIgnore untypedMayBeContainer() resolved the origins before
			return []; // @codeCoverageIgnore untypedMayBeContainer() resolved the origins before
		}
	}

	/**
	 * The untyped parameters a value of these origins is, or is read from, where it is passed on, for the removals.
	 *
	 * @param list<list<string>> $origins
	 * @return list<FedParameter>
	 */
	public function passedOnOfOrigins(?string $class, string $member, array $origins): array
	{
		$site = ComponentAdd::fromArray('', [ComponentAdd::HAND, $class, $member, $origins, [], [], 0, [], null, []]);
		$feds = [];
		foreach ($origins as $origin) {
			foreach ($this->passedOnOf($origin, $site) as $fed) {
				if (!in_array($fed, $feds, true)) {
					$feds[] = $fed;
				}
			}
		}

		return $feds;
	}

	/** Whether the type is an array or an iterable that says nothing of its items. */
	private static function hasUnknownItems(Type $type): bool
	{
		$type = TypeCombinator::removeNull($type);
		$item = $type->isIterable()->yes() && $type->isObject()->no() ? $type->getIterableValueType() : null;

		return $item instanceof MixedType && !$item instanceof TemplateType && !$item->isExplicitMixed();
	}

	/**
	 * Whether an untyped property of objects of these classes may hold a component, or with $elements an element of it
	 * at any depth, also of a property declared an array of unknown items, may be one.
	 *
	 * @param list<string> $classes
	 * @return bool|null null where it is not a property this judges: not declared on one of the classes, typed, static,
	 *   of a trait or of an anonymous class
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
			$collection = $elements && self::hasUnknownItems($type);
			if (
				!$collection
				&& (!$type instanceof MixedType || $type instanceof TemplateType || $type->isExplicitMixed())
			) {
				return null;
			}

			$native = $class->getNativeReflection();
			if (!$native->hasProperty($property)) {
				return null; // @codeCoverageIgnore PHPStan found the native property just above
			}

			$reflection = $native->getProperty($property);
			if ($reflection->isStatic() || (!$collection && $reflection->hasType())) {
				return null;
			}

			$declaring = $reflection->getDeclaringClass()->getName();
			if (!$this->reflectionProvider->hasClass($declaring)) {
				return null; // @codeCoverageIgnore the declaring class is the reflected class or its ancestor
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

	/**
	 * Whether the writes of an untyped property may give it a component; a write the analysis cannot see or judge
	 * counts.
	 */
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

	/** Whether a judgement since then met a property still being judged. */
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

	/**
	 * The writes of the code allowed to write the property: the declaring class, its traits and, for a protected
	 * property, its first-party ancestors.
	 *
	 * @return list<PropertyWrite>|null null where a file of them cannot be read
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

	/**
	 * The untyped parameters whose values the writes of a property of these classes give it, where the property is
	 * judged as holding none (propertyMayHold()).
	 *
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

	/**
	 * The traits a class uses itself, and those they use.
	 *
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

	/**
	 * Whether a written value is proved a component: a `new` of a component class, a type whose object part is a
	 * component class or of no known class, an untyped value in component context.
	 *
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

	/**
	 * Whether a call handed the property may take it by reference: a parameter so declared, or a callee not known.
	 *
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

	/**
	 * Whether a value is a child read from a container (`$c['x']`, getComponent(), offsetGet(), a
	 * createComponent<Name>() result, getComponents() or getControls() iterated), never a presenter.
	 *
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

		// A fluent call keeps the child it is called on only where the method returns `$this` on every return; a
		// nullsafe call gives that child or null, which is no component.
		$receiver = array_slice($origin, 2);

		return $receiver !== []
			&& $this->readsChild($receiver, $owner, $ofForm, $parents)
			&& $this->returnsThis($receiver, $origin[1] ?? '', $owner);
	}

	/**
	 * Whether a `getParent()` receiver is a form part, whose parent is a form container: a form control, a child read
	 * from a form container, a form container that cannot be a form.
	 *
	 * @param list<string> $receiver
	 */
	private function parentIsFormPart(array $receiver, ?string $owner): bool
	{
		if ($receiver === []) {
			return false; // @codeCoverageIgnore the extractor wraps a non-empty origin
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

	/**
	 * Whether the container a child path of `$this` reads its last name from is a form container: `$this` for one name,
	 * else the child the path before it names, by the tree.
	 */
	private function childOfForm(string $path, ?string $owner): bool
	{
		if ($owner === null) {
			return false; // @codeCoverageIgnore a child origin carries its class as the owner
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

	/**
	 * Whether the method each class the receiver may be resolves to returns `$this` on every return, read from its
	 * body; each class and method it relied on is a hop (fluentHops).
	 *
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

	/**
	 * Whether a known subclass of a hop's class overrides its method not to return `$this` on every return, by the
	 * overrides the workers sent (fluentOverridesOf()), by reflection for a class no worker read.
	 *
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

	/**
	 * The methods a component class declares that override a method of its parent returning `$this` on every return and
	 * do not themselves (an abstract one included), with the class's ancestors.
	 *
	 * @return FluentOverrides|null null where it has none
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
		foreach (NamedMethods::declaredBy($native) as $method) {
			$name = $method->getName();
			if (
				$method->isStatic()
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

	/**
	 * The first-party files whose method bodies decided whether a fluent call keeps a child, so far in this process.
	 *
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

	/**
	 * Whether an object of the class is an application component that is no form part, which no child of a form
	 * container is.
	 *
	 * @param Profile $profile
	 */
	private static function isApplicationComponent(array $profile): bool
	{
		if ($profile[0] === null) {
			return false; // @codeCoverageIgnore asked only for a known class
		}

		$own = [strtolower($profile[0]), ...$profile[2]];

		return in_array(strtolower(ApplicationComponent::class), $own, true)
			&& !in_array(strtolower(FormsContainer::class), $own, true);
	}

	/**
	 * Whether an object of the class is a presenter, which no child read gives.
	 *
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
				$item = $inner === null ? null : $inner->getIterableValueType();

				return $item instanceof MixedType && $this->readsChild($origin, $owner)
					? new ObjectType(IComponent::class)
					: $item;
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

	/**
	 * What the calls of a first-party class's constructor in first-party code pass at a parameter's position, in a
	 * project: by `new`, `parent::__construct()` of a subclass and `new static` in an ancestor.
	 *
	 * @param string|null $declaredKey the key of the declared type for a worker resolving a fact (resolvedOf()), which
	 *   leaves the calls to the end of the run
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

	/**
	 * What a call may pass that the parameter's declared type admits: anything else throws a TypeError.
	 *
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

	/** Whether a call may run the constructor the class declares. */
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

	/** The type of `$this` of a trait: an object of a class using it, in a project one of the first-party classes. */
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

	/**
	 * Whether an add to `$this` in the constructor of the class or of an ancestor is part of the construction the tree
	 * traced.
	 */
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

	/**
	 * Whether a method of PHP's own classes may run code or write an object: a bound closure, and reflection invoking a
	 * method, constructing a class, writing a property or reinitialising a lazy object.
	 */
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

	/**
	 * Whether a class adds no child but through the component model's own API: nette/* and the library's own models of
	 * runtimes, whose bodies never run.
	 */
	private static function addsNothing(string $class): bool
	{
		return strncmp($class, 'Nette\\', 6) === 0 || strncmp($class, self::LIBRARY, strlen(self::LIBRARY)) === 0;
	}

	/** The class or trait whose body a method is: a trait's method is declared by the class using it. */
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

	public function isFirstParty(string $file): bool
	{
		return $this->boundary->isFirstParty($file);
	}

}
