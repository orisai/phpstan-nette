<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use Nette\ComponentModel\IComponent;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Tree\ChildAdds;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\Support\PackageType;
use PhpParser\Node\Name;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\StaticType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use Throwable;
use function array_key_exists;
use function array_merge;
use function array_slice;
use function array_values;
use function count;
use function implode;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function pack;
use function realpath;
use function rtrim;
use function serialize;
use function sha1;
use function sprintf;
use function str_replace;
use function strlen;
use function strncmp;
use function strrpos;
use function strtolower;
use function substr;
use const DIRECTORY_SEPARATOR;

/**
 * @phpstan-type FileFacts array{string, string|null, array<int, array{ComponentAdd, array{list<Type>, list<string>}|null}|string>, list<list<list<string>>>|null}
 */
// Whether first-party code can add a child of a name to an object that may be of a class after its constructor: an add
// of that name or of a name that is not a literal on a receiver that may be of the class (one of its ancestors or
// subtypes), the object handed to code the index does not read whose parameter accepts it, a first-party subclass
// declaring the factory of the name or overriding createComponent(), and an ancestor or trait outside first-party code
// and nette/*. Each answer is the reasons, none when nothing can, and a value of everything it matched.
final class ComponentAdds implements ChildAdds
{

	private const NETTE_FORM = 'Nette\Application\UI\Form';

	private const MAX_REASONS = 3;

	private const UNTYPED_RECEIVER = "\0untyped";

	private const OBJECT_RECEIVER = 'an object the analysis cannot type';

	private AddFacts $source;

	private ComponentChildren $children;

	private ReflectionProvider $reflectionProvider;

	/** @var list<string> */
	private array $paths = [];

	/** @var list<string> */
	private array $analysed = [];

	private string $root;

	private bool $project;

	private ?DeclaredHierarchy $hierarchy = null;

	/** @var array<int, FileFacts> */
	private array $facts = [];

	private bool $read = false;

	/** @var array<string, Type|null> */
	private array $originTypes = [];

	/** @var array<string, list<array{string, list<ParameterReflection>|null}>> */
	private array $callees = [];

	/** @var array<string, array{list<string>, string}> */
	private array $answers = [];

	/** @var array<string, array{list<Type>, list<string>}|false> */
	private array $passed = [];

	private bool $local = false;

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
		string $projectRoot
	)
	{
		$this->project = $packageType->get() === PackageType::PROJECT;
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
	}

	// The same judgement over other facts, nothing of this one's answers kept.
	public function withFacts(AddFacts $facts): self
	{
		$adds = clone $this;
		$adds->source = $facts;
		$adds->hierarchy = null;
		$adds->facts = [];
		$adds->read = false;
		$adds->originTypes = [];
		$adds->callees = [];
		$adds->answers = [];
		$adds->passed = [];
		$adds->local = false;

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
				return $this->writesComponent($add) && $this->mayBe($this->typeOf($add), $any);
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

			return !$closed && $this->mayBe($value, $any);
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

	/**
	 * @return list<string>
	 */
	public function reasons(string $className, string $name): array
	{
		return $this->answer($className, $name)[0];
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
		return $this->collect($className, $name, null);
	}

	/**
	 * @return array{list<string>, string}
	 */
	private function answer(string $className, string $name): array
	{
		$key = self::key($className, $name);
		if (isset($this->answers[$key])) {
			return $this->answers[$key];
		}

		$reasons = [];
		foreach ($this->collect($className, $name, self::MAX_REASONS + 1) as [$reason]) {
			$reasons[] = $reason;
		}

		if ($reasons === ['the class is not known']) {
			return $this->answers[$key] = [$reasons, 'missing'];
		}

		$shown = count($reasons) > self::MAX_REASONS
			? [...array_slice($reasons, 0, self::MAX_REASONS), 'others']
			: $reasons;

		return $this->answers[$key] = [$shown, sha1(serialize($shown))];
	}

	// Every reason with the site it was found at, a reason text once unless a limit is given; the facts are read until
	// the limit of distinct reasons is reached.

	/**
	 * @return list<array{string, ComponentAdd|null}>
	 */
	private function collect(string $className, string $name, ?int $limit): array
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return [['the class is not known', null]];
		}

		$class = $this->reflectionProvider->getClass($className);
		$object = new ObjectType($className);
		$reasons = [];
		$found = [];
		foreach (array_merge($class->getParents(), array_values($class->getTraits(true))) as $ancestor) {
			$file = $ancestor->getFileName();
			if (($file === null || !$this->isFirstParty($file)) && strncmp($ancestor->getName(), 'Nette\\', 6) !== 0) {
				$reasons[] = sprintf('it extends %s, which the analysis does not read', $ancestor->getName());
				$found[] = [$reasons[count($reasons) - 1], null];
			}
		}

		foreach ($this->subclassReasons($class, $name) as $reason) {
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
				$this->facts[] = [$file, $encoded, [], $this->source->sitesOf($file)];
			}

			$this->source->release();
		}

		return $this->facts;
	}

	/**
	 * @return array<int, array{ComponentAdd, array{list<Type>, list<string>}|null}|string>
	 */
	private function records(int $index): array
	{
		[$file, $encoded, , $sites] = $this->facts[$index];
		if ($encoded !== null) {
			$records = [];
			foreach (ComponentAddIndex::decode($encoded) as $data) {
				$records[] = $data[0] === ComponentAdd::ADD && ($data[4][0] ?? null) === 'lit'
					? self::literal($data[4][1]) . ComponentAddIndex::encode([$data])
					: [ComponentAdd::fromArray($file, $data), null];
			}

			$this->facts[$index] = [$file, null, $records, $sites];
		}

		return $this->facts[$index][2];
	}

	private static function literal(string $name): string
	{
		return pack('N', strlen($name)) . $name;
	}

	private function hierarchy(): DeclaredHierarchy
	{
		if ($this->local) {
			throw new NeedsEveryFile();
		}

		if ($this->hierarchy === null) {
			$this->hierarchy = new DeclaredHierarchy($this->reflectionProvider, $this->source->declarations());
		}

		return $this->hierarchy;
	}

	/**
	 * @return list<string>
	 */
	private function subclassReasons(ClassReflection $class, string $name): array
	{
		$factory = ContainerLazyRead::factoryMethodFor($name);
		$reasons = [];
		foreach ($this->hierarchy()->classes() as $subclassName) {
			if (
				$subclassName === $class->getName()
				|| !$this->hierarchy()->mayDerive($subclassName, $class)
				|| !$this->hierarchy()->mayHaveFactory($subclassName, $factory)
				|| !$this->reflectionProvider->hasClass($subclassName)
				|| !$this->reflectionProvider->getClass($subclassName)->isSubclassOfClass($class)
			) {
				continue;
			}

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
		}

		return $reasons;
	}

	/**
	 * @param array{list<Type>, list<string>}|null $value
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
			|| $this->constructs($add, $class)
			|| !$this->mayBe($this->valueOf($index, $at, $add, $value, $any), $object)
		) {
			return null;
		}

		if (!$this->writesComponent($add)) {
			unset($this->facts[$index][2][$at]);

			return null;
		}

		if (!$this->typedSitesAdd($index, $at, $add, $object)) {
			return null;
		}

		return $added === null
			? sprintf('%s adds a child under a name that is not a literal', $this->who($add))
			: sprintf('%s adds it', $this->who($add));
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
	 * @param array{list<Type>, list<string>}|null $value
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

		if (!$this->mayBe($this->valueOf($index, $at, $add, $value, $any), $object)) {
			return null;
		}

		[$calleeLists, $complete] = $this->typedCallees($index, $at, $add, $object);
		$open = false;
		foreach ($calleeLists as $callees) {
			$reason = $this->handedTo($add, $callees, $name, $object, $any, $open);
			if ($reason !== null) {
				return $reason;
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

	private function typedSitesAdd(int $index, int $at, ComponentAdd $add, ObjectType $object): bool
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
						($key[0] === 'r' && !$this->typedMayBe($type[0], $object))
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
	private function typedCallees(int $index, int $at, ComponentAdd $add, ObjectType $object): array
	{
		$callees = $this->callees($add);
		$sites = $this->sitesAt($index, $at);
		if ($sites === null || $sites === []) {
			return [[$callees], true];
		}

		$untyped = in_array($callees, [[[self::UNTYPED_RECEIVER, null]], [[self::OBJECT_RECEIVER, null]]], true)
			&& $add->getCallee()[0] === 'method';
		$lists = [];
		$complete = true;
		foreach ($sites as $site) {
			$targets = $callees;
			foreach ($site as $key) {
				$type = $this->source->typeAt($add->getFile(), substr($key, 1));
				if ($type === null || $type[0] === TypedAddSites::OBJECT) {
					continue;
				}

				if ($key[0] === 'a' && !$this->typedMayBe($type[0], $object)) {
					$complete = false;

					continue 2;
				}

				if ($key[0] === 'c' && $type[0] === TypedAddSites::UNRELATED) {
					$targets = [];
				} elseif ($key[0] === 'c' && $type[0] === TypedAddSites::COMPONENT_MIXED) {
					$targets = [[self::UNTYPED_RECEIVER, null]];
				} elseif ($key[0] === 'c' && $untyped && is_array($type[0])) {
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

	// An untyped value may be a container only where it comes from a component (ruling of 2026-11-24): what a call, a
	// property or an element of a component gives, or anything of a component class's own body the syntax cannot follow.

	/**
	 * @param list<string> $origin
	 */
	private function componentContext(array $origin, ComponentAdd $add): bool
	{
		$kind = $origin[0] ?? '';
		$inner = $kind === 'call' || $kind === 'prop'
			? array_slice($origin, 2)
			: ($kind === 'dim' || $kind === 'iter' ? array_slice($origin, 1) : null);
		if ($inner !== null && $inner !== []) {
			$type = $this->typeOfOrigin($inner, $add->getClass(), 0);
			if ($type === null) {
				return false;
			}

			return $type instanceof MixedType
				? $this->componentContext($inner, $add)
				: (new ObjectType(IComponent::class))->isSuperTypeOf($type)->yes();
		}

		$owner = $add->getClass();

		return $owner !== null
			&& $this->reflectionProvider->hasClass($owner)
			&& $this->reflectionProvider->getClass($owner)->is(IComponent::class);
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
	 * @param array{list<Type>, list<string>}|null $value
	 * @return array{list<Type>, list<string>}
	 */
	private function valueOf(int $index, int $at, ComponentAdd $add, ?array $value, Type $any): array
	{
		if ($value === null) {
			$value = $this->typeOf($add);
			if ($this->mayBe($value, $any)) {
				$this->facts[$index][2][$at] = [$add, $value];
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

		return $parameter === null || !$parameter->getType()->isSuperTypeOf($object)->no();
	}

	// The code a call may run that the index does not read, with its parameters where they are known: a vendor body
	// outside nette/*, a call the index cannot resolve, and nette/application's form constructor, which adds the form
	// to its first argument.

	/**
	 * @return list<array{string, list<ParameterReflection>|null}>
	 */
	private function callees(ComponentAdd $add): array
	{
		$key = $add->getClass() . "\0" . implode("\1", $add->getCallee());
		if (isset($this->callees[$key])) {
			return $this->callees[$key];
		}

		$callee = $add->getCallee();
		$targets = [];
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
		} catch (Throwable $e) {
			$targets = [['a call the analysis cannot resolve', null]];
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
			($file !== false && $this->isFirstParty($file))
			|| strncmp($declaring, 'Nette\\', 6) === 0
			|| ($constructor->isInternal() && !self::runsCode($declaring))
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
			return [[sprintf('%s::%s()', $className, $method), null]];
		}

		$reflection = $native->getMethod($method);
		$declaring = $reflection->getDeclaringClass()->getName();
		$file = $reflection->getFileName();
		if (
			($file !== false && $this->isFirstParty($file))
			|| strncmp($declaring, 'Nette\\', 6) === 0
			|| ($reflection->isInternal() && !self::runsCode($declaring))
		) {
			return [];
		}

		return [[
			sprintf('%s::%s()', $declaring, $reflection->getName()),
			$class->getNativeMethod($method)->getVariants()[0]->getParameters(),
		]];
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
			if ($function->isBuiltin() || ($file !== null && $this->isFirstParty($file))) {
				return [];
			}

			return [[$function->getName() . '()', $function->getVariants()[0]->getParameters()]];
		}

		return [[$name . '()', null]];
	}

	// What the value of a site may be: the declared types it may have, and the classes a `new` creates exactly.

	/**
	 * @return array{list<Type>, list<string>}
	 */
	private function typeOf(ComponentAdd $add): array
	{
		$types = [];
		$exact = [];
		foreach ($add->getOrigins() as $origin) {
			if (($origin[0] ?? '') === 'param' && $add->getClass() !== null) {
				$declared = $this->typeOfOrigin(array_slice($origin, 2), $add->getClass(), 0);
				$passed = $declared === null ? null : $this->passedTo($add->getClass(), (int) $origin[1], $declared);
				if ($passed !== null) {
					$types = array_merge($types, $passed[0]);
					$exact = array_merge($exact, $passed[1]);

					continue;
				}
			}

			if (($origin[0] ?? '') === 'new') {
				$class = $this->className($origin[1], $add->getClass());
				if ($class !== null && $this->reflectionProvider->hasClass($class)) {
					$exact[] = $class;

					continue;
				}
			}

			$type = $this->typeOfOrigin($origin, $add->getClass(), 0);
			if ($type !== null && (!$type instanceof MixedType || $this->componentContext($origin, $add))) {
				$types[] = $type;
			}
		}

		return [$types, $exact];
	}

	/**
	 * @param list<string> $origin
	 */
	private function typeOfOrigin(array $origin, ?string $owner, int $depth): ?Type
	{
		$key = $owner . "\0" . implode("\1", $origin);
		if (array_key_exists($key, $this->originTypes)) {
			return $this->originTypes[$key];
		}

		try {
			$type = $this->resolve($origin, $owner, $depth);
		} catch (NeedsEveryFile $e) {
			throw $e;
		} catch (Throwable $e) {
			$type = new MixedType();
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
			case 'this':
				return $owner === null ? new MixedType() : new ObjectType($owner);
			case 'trait':
				return $this->traitUsers($origin[1]);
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
			default:
				return new MixedType();
		}
	}

	// A parameter of a constructor of a first-party class is, in a project, what the calls of the constructor in
	// first-party code pass at its position, by its name or unpacked: `new`, `parent::__construct()` of a subclass,
	// `new static` in an ancestor. A call passing nothing there passes no object; a call the index cannot resolve hands
	// its arguments to unread code on its own.

	/**
	 * @return array{list<Type>, list<string>}|null
	 */
	private function passedTo(string $className, int $position, Type $declared): ?array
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
			throw new NeedsEveryFile();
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
	 * @param array{list<Type>, list<string>} $values
	 * @return array{list<Type>, list<string>}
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

		$classes = $receiver->getObjectClassNames();
		if ($classes === []) {
			return new MixedType();
		}

		$types = [];
		foreach ($classes as $class) {
			$types[] = $this->reflectionProvider->hasClass($class)
				? $map($this->reflectionProvider->getClass($class))
				: new MixedType();
		}

		return TypeCombinator::union(...$types);
	}

	private function propertyType(ClassReflection $class, string $property): Type
	{
		return $class->hasInstanceProperty($property)
			? $class->getInstanceProperty($property, new OutOfClassScope())->getReadableType()
			: new MixedType();
	}

	private function returnType(ClassReflection $class, string $method): Type
	{
		if (!$class->hasMethod($method)) {
			return new MixedType();
		}

		$type = $class->getMethod($method, new OutOfClassScope())->getVariants()[0]->getReturnType();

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

	// PHP's own classes add no child, but a closure bound to an object runs as it, and reflection calls any method.
	private static function runsCode(string $class): bool
	{
		return $class === 'Closure' || strncmp($class, 'Reflection', 10) === 0;
	}

	/**
	 * @param array{list<Type>, list<string>} $value
	 */
	private function mayBe(array $value, Type $object): bool
	{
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

		$file = $add->getFile();
		$relative = strncmp($file, $this->root, strlen($this->root)) === 0 ? substr($file, strlen($this->root)) : $file;

		$where = $member === '{main}'
			? sprintf('the script %s', str_replace('\\', '/', $relative))
			: sprintf('%s() in %s', $member, str_replace('\\', '/', $relative));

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
