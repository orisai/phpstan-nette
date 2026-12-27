<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Support\AiLog;
use OriPhpstan\Nette\Component\Adds\ComponentAddExtractor;
use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Adds\TypedAddSites;
use OriPhpstan\Trace\Support\FileReplacement;
use OriPhpstan\Trace\Support\TestCode;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Unset_;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Generic\TemplateType;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_values;
use function count;
use function in_array;
use function strrpos;
use function strtolower;
use function substr;

/**
 * Every operation of an analysed file that may detach a component from its parent, with the classes PHPStan's types
 * allow for the object it detaches from and the child it detaches; test code is not counted, as for the adds.
 *
 * @phpstan-import-type Described from ComponentRemovals
 * @phpstan-import-type Fed from ComponentRemovals
 * @phpstan-import-type Removal from ComponentRemovals
 * @phpstan-import-type Receiver from ComponentAddExtractor
 *
 * @implements Collector<Node, non-empty-list<Removal>>
 */
final class ComponentRemovalCollector implements Collector
{

	private bool $enabled;

	private TestCode $testCode;

	private ReflectionProvider $reflectionProvider;

	private ComponentAdds $adds;

	private Parser $parser;

	private ?string $analysed = null;

	/** @var array<string, array<string, Receiver>> by the file holding the code */
	private array $receivers = [];

	/** @var array<string, array<string, array{string|null, string, list<list<string>>}>> by the file holding the code */
	private array $arguments = [];

	private ?ComponentAdds $local = null;

	private FileReplacement $replacement;

	public function __construct(
		bool $enabled,
		TestCode $testCode,
		ReflectionProvider $reflectionProvider,
		ComponentAdds $adds,
		Parser $parser,
		?FileReplacement $replacement = null
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
		$this->enabled = $enabled;
		$this->testCode = $testCode;
		$this->reflectionProvider = $reflectionProvider;
		$this->adds = $adds;
		$this->parser = $parser;
	}

	public function getNodeType(): string
	{
		return Node::class;
	}

	/**
	 * @return non-empty-list<Removal>|null
	 */
	public function processNode(Node $node, Scope $scope): ?array
	{
		if (AiLog::skips('adds')) {
			return null;
		}

		if (
			!$node instanceof MethodCall
			&& !$node instanceof NullsafeMethodCall
			&& !$node instanceof StaticCall
			&& !$node instanceof Unset_
			&& !$node instanceof Array_
			&& !$node instanceof Assign
			&& !$node instanceof New_
			&& !$node instanceof FuncCall
		) {
			return null;
		}

		if (!$this->enabled || $this->testCode->isExcluded($scope->getFile())) {
			return null;
		}

		$removals = $node instanceof New_ || $node instanceof FuncCall ? [] : $this->removals($node, $scope);
		if ($node instanceof CallLike) {
			$removals = [...$removals, ...$this->passedOn($node, $scope)];
		}

		if ($removals === []) {
			return null;
		}

		$trait = $scope->isInTrait() ? $scope->getTraitReflection()->getFileName() : null;
		if ($trait !== null) {
			foreach ($removals as $index => $removal) {
				$removal[4] = $this->replacement->toProject($trait);
				$removals[$index] = $removal;
			}
		}

		return $removals;
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall|Unset_|Array_|Assign $node
	 * @return list<Removal>
	 */
	private function removals(Node $node, Scope $scope): array
	{
		$line = $node->getStartLine();
		if ($node instanceof Assign) {
			if (
				!$node->var instanceof ArrayDimFetch
				|| !$node->expr instanceof String_
				|| !self::isDetaching($node->expr->value)
			) {
				return [];
			}

			$array = $node->var->var;
			$type = $scope->getType($array);
			[$receivers, $feds] = $type instanceof MixedType
				? $this->receiver($array, $scope)
				: [$this->described($type->getIterableValueType()), []];

			return self::removal(ComponentRemovals::DYNAMIC, $line, $receivers, $feds);
		}

		if ($node instanceof Unset_) {
			$removals = [];
			foreach ($node->vars as $var) {
				if (!$var instanceof ArrayDimFetch) {
					continue;
				}

				[$receivers, $feds] = $this->receiver($var->var, $scope);
				foreach (self::removal(ComponentRemovals::UNSET, $line, $receivers, $feds) as $removal) {
					$removals[] = $removal;
				}
			}

			return $removals;
		}

		if ($node instanceof Array_) {
			return [...$this->callable($node, $scope), ...$this->namedInArray($node, $scope)];
		}

		$names = $node->name instanceof Identifier
			? [$node->name->toLowerString()]
			: self::names($scope->getType($node->name));
		if (!self::mayDetach($names)) {
			return [];
		}

		if ($node instanceof StaticCall) {
			if (!$scope->isInClass()) {
				return [];
			}

			$receiver = [[ComponentRemovals::describeClass($scope->getClassReflection())], []];
		} else {
			$receiver = $this->receiver($node->var, $scope);
		}

		if ($receiver === [[], []]) {
			return [];
		}

		$args = $node->isFirstClassCallable() || $node->isPartialFunctionApplication()
			? null
			: array_values(
				$node->getArgs(),
			);

		return $this->called($names, $receiver, $args, $line, $scope);
	}

	/**
	 * The untyped parameters a call passes on to an untyped parameter of first-party code, whose removals the calls of
	 * the first one do not show.
	 *
	 * @return list<Removal>
	 */
	private function passedOn(CallLike $call, Scope $scope): array
	{
		if ($call->isFirstClassCallable()) {
			return [];
		}

		$removals = [];
		foreach (array_values($call->getRawArgs()) as $position => $arg) {
			if (!$arg instanceof Arg || !self::holdsUntyped($scope->getType($arg->value))) {
				continue;
			}

			$local = $this->localFor($scope);
			$feds = null;
			foreach (ComponentArgumentCollector::callees($call, $scope, $this->reflectionProvider) as $callee) {
				[$class, $name, $parameters, $file] = $callee;
				if (
					$file === null
					|| !$local->isFirstParty($file)
					|| !self::takesUntyped($parameters, $arg, $position)
				) {
					continue;
				}

				if ($feds === null) {
					$argument = $this->argumentsOf($scope)[TypedAddSites::key($arg->value) ?? ''] ?? null;
					$feds = $argument === null ? [] : $local->passedOnOfOrigins(...$argument);
					$this->trackBodies($local, $scope);
				}

				$own = $scope->isInClass() ? strtolower($scope->getClassReflection()->getName()) : null;
				foreach ($feds as $fed) {
					$recursion = $own === $class
						&& $fed[0] === $name
						&& $fed[1] === $position
						&& !isset($fed[3])
						&& !isset($fed[4])
						&& !$arg->value instanceof Array_;
					if (!$recursion) {
						$removals[] = [
							ComponentRemovals::PASSED_ON,
							$call->getStartLine(),
							[],
							null,
							null,
							$fed,
							null,
						];
					}
				}
			}
		}

		return $removals;
	}

	/** Whether a value, or one an array of it holds, has no declared type. */
	private static function holdsUntyped(Type $type): bool
	{
		for ($depth = 0; $depth < 3; $depth++) {
			if ($type instanceof MixedType) {
				return !ComponentAdds::isData($type);
			}

			if ($type->isIterable()->no()) {
				return false;
			}

			$type = $type->getIterableValueType();
		}

		return false;
	}

	/**
	 * @param list<ParameterReflection> $parameters
	 */
	private static function takesUntyped(array $parameters, Arg $arg, int $position): bool
	{
		foreach ($parameters as $at => $parameter) {
			$takes = $arg->name !== null
				? $arg->name->toString() === $parameter->getName()
				: $at === $position || ($arg->unpack && $at > $position) || ($at < $position && $parameter->isVariadic());
			if ($takes && $parameter->getType() instanceof MixedType && !ComponentAdds::isData($parameter->getType())) {
				return true;
			}
		}

		return false;
	}

	/**
	 * `[$object, $name]`: the method of the object a name that is not known, or a detaching one, names.
	 *
	 * @return list<Removal>
	 */
	private function callable(Array_ $array, Scope $scope): array
	{
		if (count($array->items) !== 2) {
			return [];
		}

		[$object, $method] = $array->items;
		if ($object->key !== null || $method->key !== null || $object->unpack || $method->unpack) {
			return [];
		}

		$methodType = $scope->getType($method->value);
		$names = self::names($methodType);
		if ($methodType->isString()->no() || !self::mayDetach($names)) {
			return [];
		}

		$objectType = $scope->getType($object->value);
		$receiver = $this->receiver($object->value, $scope);
		if (
			$receiver[0] !== null
			&& !ComponentAdds::isData($objectType)
			&& !$objectType->isString()->no()
			&& $scope->isInClass()
		) {
			$receiver[0][] = ComponentRemovals::describeClass($scope->getClassReflection());
		}

		if ($receiver === [[], []]) {
			return [];
		}

		return $this->called(
			$names,
			$receiver,
			null,
			$array->getStartLine(),
			$scope,
		);
	}

	/**
	 * A string naming a detaching method among the items of an array holding something that may be an object, which a
	 * callable may be made of later: one removal of any name for each such item.
	 *
	 * @return list<Removal>
	 */
	private function namedInArray(Array_ $array, Scope $scope): array
	{
		$named = false;
		foreach ($array->items as $item) {
			$named = $named || ($item->value instanceof String_ && self::isDetaching($item->value->value));
		}

		[$object, $method] = count($array->items) === 2 ? $array->items : [null, null];
		if (
			!$named
			|| (
				$object !== null
				&& $method !== null
				&& $method->value instanceof String_
				&& $object->key === null
				&& $method->key === null
				&& !$object->unpack
			)
		) {
			return [];
		}

		$removals = [];
		foreach ($array->items as $item) {
			if ($item->value instanceof String_ || $item->unpack) {
				continue;
			}

			[$receivers, $feds] = $this->receiver($item->value, $scope);
			foreach (self::removal(ComponentRemovals::DYNAMIC, $array->getStartLine(), $receivers, $feds) as $removal) {
				$removals[] = $removal;
			}
		}

		return $removals;
	}

	/**
	 * @param list<string>|null $names lowercase, null where not known
	 * @param array{list<Described>|null, list<Fed>} $receiver
	 * @param list<Arg>|null $args null where not known
	 * @return list<Removal>
	 */
	private function called(?array $names, array $receiver, ?array $args, int $line, Scope $scope): array
	{
		[$receivers, $feds] = $receiver;
		if ($names === null) {
			return self::variants(ComponentRemovals::DYNAMIC, $line, $receivers, $feds);
		}

		$first = $args === null ? null : self::first($args);
		$removals = [];
		foreach ($names as $name) {
			$variants = [];
			if ($name === 'removecomponent') {
				[$children, $childFeds] = $first === null ? [null, []] : $this->receiver($first, $scope);
				$variants = self::variants(ComponentRemovals::REMOVE, $line, $receivers, $feds, $children, $childFeds);
			} elseif ($name === 'offsetunset') {
				$variants = self::variants(ComponentRemovals::UNSET, $line, $receivers, $feds);
			} elseif (
				$name === 'setparent'
				&& ($first === null || !$scope->getType($first)->isNull()->no())
			) {
				$variants = self::variants(ComponentRemovals::DETACH, $line, $receivers, $feds);
			}

			foreach ($variants as $variant) {
				$removals[] = $variant;
			}
		}

		return $removals;
	}

	/**
	 * @param ComponentRemovals::REMOVE|ComponentRemovals::UNSET|ComponentRemovals::DETACH|ComponentRemovals::DYNAMIC $kind
	 * @param list<Described>|null $receivers
	 * @param list<Fed> $feds
	 * @return list<Removal>
	 */
	private static function removal(string $kind, int $line, ?array $receivers, array $feds): array
	{
		return $receivers === [] && $feds === [] ? [] : self::variants($kind, $line, $receivers, $feds);
	}

	/**
	 * One removal for each untyped parameter the receiver and the child may be (none: the removal itself).
	 *
	 * @param ComponentRemovals::REMOVE|ComponentRemovals::UNSET|ComponentRemovals::DETACH|ComponentRemovals::DYNAMIC $kind
	 * @param list<Described>|null $receivers
	 * @param list<Fed> $feds
	 * @param list<Described>|null $children
	 * @param list<Fed> $childFeds
	 * @return list<Removal>
	 */
	private static function variants(
		string $kind,
		int $line,
		?array $receivers,
		array $feds,
		?array $children = null,
		array $childFeds = []
	): array
	{
		$removals = [];
		foreach ($feds === [] ? [null] : $feds as $fed) {
			foreach ($childFeds === [] ? [null] : $childFeds as $childFed) {
				$removals[] = [$kind, $line, $receivers, $children, null, $fed, $childFed];
			}
		}

		return $removals;
	}

	/**
	 * The classes the object an expression gives may be and, where it may be none but the object an untyped parameter
	 * is given, those parameters; an untyped value counts only in component context.
	 *
	 * @return array{list<Described>|null, list<Fed>} the classes, [] where none and null where any, and the parameters
	 */
	private function receiver(Expr $expr, Scope $scope): array
	{
		$type = $scope->getType($expr);
		if (!$type instanceof MixedType || $type instanceof TemplateType) {
			return [$this->described($type), []];
		}

		if (ComponentAdds::isData($type)) {
			return [[], []];
		}

		if (!$expr instanceof Variable) {
			$local = $this->localFor($scope);
			$described = TypedAddSites::describe($expr, $type, $scope, $local);
			$feds = [];
			if (
				$described !== TypedAddSites::COMPONENT_MIXED
				&& ($expr instanceof PropertyFetch || $expr instanceof NullsafePropertyFetch)
				&& $expr->name instanceof Identifier
			) {
				$parameters = $local->propertyParameters(
					TypeCombinator::removeNull($scope->getType($expr->var))->getObjectClassNames(),
					$expr->name->toString(),
				);
				foreach ($parameters as [$class, $method, $position]) {
					$feds[] = [
						strtolower($method),
						$position,
						ComponentRemovals::describeClass($this->reflectionProvider->getClass($class))[1],
					];
				}
			}

			if (
				$described !== TypedAddSites::COMPONENT_MIXED
				&& $expr instanceof ArrayDimFetch
				&& $expr->var instanceof Variable
			) {
				$collection = TypedAddSites::key($expr->var);
				$parameter = $collection === null ? null : ($this->receiversOf($scope)[$collection][3] ?? null);
				if ($parameter !== null) {
					$feds[] = $this->fed($parameter, $scope, true);
				}
			}

			$this->trackBodies($local, $scope);

			return [$described === TypedAddSites::COMPONENT_MIXED ? null : [], $feds];
		}

		$key = TypedAddSites::key($expr);
		$receiver = $key === null ? null : $this->receiversOf($scope)[$key] ?? null;
		if ($receiver === null) {
			return [null, []];
		}

		[$class, $member, $origins, $parameter, $elementOf] = $receiver;
		$local = $this->localFor($scope);
		$container = $local->untypedMayBeContainer($class, $member, $origins);
		$this->trackBodies($local, $scope);

		if ($container) {
			return [null, []];
		}

		$feds = $parameter === null ? [] : [$this->fed($parameter, $scope, false)];
		foreach ($elementOf as $collection) {
			$feds[] = $this->fed($collection, $scope, true);
		}

		// A copy of the parameter, a deeper element of it and a callback's parameter over it: what the variable's origins
		// read of an untyped parameter, deep reads as any object once a call gives the parameter a component.
		foreach ($local->fedsOfOrigins($class, $member, $origins) as $fed) {
			$known = false;
			foreach ($feds as $seen) {
				$known = $known || ($seen[0] === $fed[0] && $seen[1] === $fed[1] && isset($seen[3]) === isset($fed[3]));
			}

			if (!$known) {
				$feds[] = $fed;
			}
		}

		$this->trackBodies($local, $scope);

		return [[], $feds];
	}

	/**
	 * An untyped parameter of the method or function the scope is in, or an element of it.
	 *
	 * @param array{string, int} $parameter
	 * @return Fed
	 */
	private function fed(array $parameter, Scope $scope, bool $element): array
	{
		$fed = [
			strtolower($parameter[0]),
			$parameter[1],
			$scope->isInClass() ? ComponentRemovals::describeClass($scope->getClassReflection())[1] : [],
		];
		if ($element) {
			$fed[3] = true;
		}

		return $fed;
	}

	/**
	 * @return array<string, Receiver>
	 */
	private function receiversOf(Scope $scope): array
	{
		$this->localFor($scope);
		$file = self::fileOf($scope);

		return $this->receivers[$file] ??= (new ComponentAddExtractor())->receivers($this->parsed($file));
	}

	/**
	 * @return array<string, array{string|null, string, list<list<string>>}>
	 */
	private function argumentsOf(Scope $scope): array
	{
		$this->localFor($scope);
		$file = self::fileOf($scope);

		return $this->arguments[$file] ??= (new ComponentAddExtractor())->givenArguments($this->parsed($file));
	}

	private static function fileOf(Scope $scope): string
	{
		return $scope->isInTrait() ? $scope->getTraitReflection()->getFileName() ?? '' : $scope->getFile();
	}

	/**
	 * @return array<Node>
	 */
	private function parsed(string $file): array
	{
		try {
			return $this->parser->parseFile($file);
		} catch (ParserErrorsException $e) { // @codeCoverageIgnore PHPStan parsed the analysed file before
			return []; // @codeCoverageIgnore PHPStan parsed the analysed file before
		}
	}

	/**
	 * The judgement of the file analysed, whose answers are kept while it is.
	 */
	private function localFor(Scope $scope): ComponentAdds
	{
		if ($this->analysed !== $scope->getFile()) {
			$this->analysed = $scope->getFile();
			$this->receivers = [];
			$this->arguments = [];
			$this->local = null;
		}

		return $this->local ??= $this->adds->local();
	}

	/**
	 * The files whose bodies the judgement read are value dependencies of the file analysed.
	 */
	private function trackBodies(ComponentAdds $local, Scope $scope): void
	{
		if (!$scope instanceof DependencyTracker) {
			return; // @codeCoverageIgnore a Scope implementation other than PHPStan's
		}

		foreach ($local->bodiesRead() as $bodyFile) {
			$scope->trackValueDependency(ComponentTreeValueExtension::class, $bodyFile);
		}
	}

	/**
	 * The argument of the first parameter: removeComponent()'s $component, setParent()'s $parent.
	 *
	 * @param list<Arg> $args
	 */
	private static function first(array $args): ?Expr
	{
		foreach ($args as $position => $arg) {
			if ($arg->unpack) {
				return null;
			}

			$name = $arg->name === null ? null : $arg->name->toLowerString();
			if ($name === null ? $position === 0 : $name === 'component' || $name === 'parent') {
				return $arg->value;
			}
		}

		return null;
	}

	/**
	 * @return list<string>|null
	 */
	private static function names(Type $type): ?array
	{
		$strings = $type->getConstantStrings();
		if ($strings === [] || !TypeCombinator::union(...$strings)->isSuperTypeOf($type)->yes()) {
			return null;
		}

		$names = [];
		foreach ($strings as $string) {
			$names[] = strtolower($string->getValue());
		}

		return $names;
	}

	/**
	 * @param list<string>|null $names
	 */
	private static function mayDetach(?array $names): bool
	{
		if ($names === null) {
			return true;
		}

		foreach ($names as $name) {
			if (in_array($name, ComponentRemovals::DETACHING, true)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A method name, or `Class::method`, naming a detaching method.
	 */
	private static function isDetaching(string $value): bool
	{
		$separator = strrpos($value, '::');
		$method = strtolower($separator === false ? $value : substr($value, $separator + 2));

		return in_array($method, ComponentRemovals::DETACHING, true);
	}

	/**
	 * @return list<Described>|null
	 */
	private function described(Type $type): ?array
	{
		return ComponentRemovals::describe($type, $this->reflectionProvider);
	}

}
