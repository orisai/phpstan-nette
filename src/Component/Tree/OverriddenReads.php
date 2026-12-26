<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use Nette\ComponentModel\IComponent;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ChildRead;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Nette\Component\Type\ReadNarrowing;
use OriPhpstan\Trace\Hierarchy\Finality;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use function array_key_exists;
use function count;
use function is_string;

/**
 * The reads of a child that run an override of the component model's offsetGet(), which may give another component than
 * the tree holds, and what the override's declared return type says of the component given.
 */
final class OverriddenReads
{

	/** The component is any object of the type the override declares, as wide as the tree's child or another. */
	public const DECLARED = 'declared';

	/** The same where the tree's child is not of the declared type, so nothing the tree knows of it holds. */
	public const REPLACED = 'replaced';

	/** Only a scanned subclass of the class the component is read from has the override. */
	public const SUBCLASS = 'subclass';

	private ComponentChildren $children;

	private ?AttachmentTracer $tracer;

	private ?Finality $finality;

	/** @var list<OverrideSource> */
	private array $sources;

	/** @var array<string, string|null> */
	private array $methods = [];

	/**
	 * @param AttachmentTracer|null $tracer finds what a local holding a container was given, null to read no local
	 * @param Finality|null $finality knows the subclasses overriding offsetGet(), null to read none
	 * @param list<OverrideSource> $sources
	 */
	public function __construct(
		ComponentChildren $children,
		?AttachmentTracer $tracer = null,
		?Finality $finality = null,
		array $sources = []
	)
	{
		$this->finality = $finality;
		$this->sources = $sources;
		$this->tracer = $tracer;
		$this->children = $children;
	}

	/**
	 * The override that gave the container of a read, itself or one it is read from, also through locals.
	 *
	 * @param Node $at the read, before which a local was assigned
	 * @param array<string, true> $followed
	 * @return array{string, self::DECLARED|self::REPLACED|self::SUBCLASS|null}|null the second item is what the component
	 *   given is known by, null where the override gave it for certain and its declared return type tells less than the
	 *   type of the read
	 */
	public function given(Expr $receiver, Node $at, Scope $scope, array $followed = []): ?array
	{
		$root = $receiver;
		$given = null;
		for ($read = $receiver; $read !== null; $read = self::receiverOf($read, $scope)) {
			$root = $read;
			$method = $this->by($read, $scope);
			if ($method !== null) {
				$known = $this->knownBy($read, $scope);

				return $known === null || $given === null ? [$method, $known] : $given;
			}

			$method = $given === null ? $this->bySubclass($read, $scope) : null;
			if ($method !== null) {
				$given = [$method, self::SUBCLASS];
			}
		}

		if (
			$this->tracer === null
			|| !$root instanceof Variable
			|| !is_string($root->name)
			|| $root->name === 'this'
			|| isset($followed[$root->name])
		) {
			return $given;
		}

		$followed[$root->name] = true;
		$type = $scope->getType($root);
		foreach ($this->tracer->valuesOf($root->name, $at, $scope, $this->bodyAt($scope)) as $value) {
			$valueScope = self::scopeOf($value, $scope);
			$of = $this->given($value, $value, $valueScope, $followed);
			$valueType = $valueScope->getType($value);
			if (
				$of === null
				|| (
					$valueType->isObject()->yes()
					&& $type->isObject()->yes()
					&& $type->isSuperTypeOf($valueType)->no()
				)
			) {
				continue;
			}

			if ($of[1] === null) {
				return $of;
			}

			if ($given === null || $of[1] === self::SUBCLASS) {
				$given = $of;
			}
		}

		return $given;
	}

	/** The scope a value a local was given is evaluated in: outside the closure that does not capture its variable. */
	private static function scopeOf(Expr $value, Scope $scope): Scope
	{
		$root = $value;
		for ($read = $value; $read !== null; $read = self::receiverOf($read, $scope)) {
			$root = $read;
		}

		while (
			$root instanceof Variable
			&& is_string($root->name)
			&& $scope->isInAnonymousFunction()
			&& $scope->hasVariableType($root->name)->no()
			&& $scope->getParentScope() !== null
		) {
			$scope = $scope->getParentScope();
		}

		return $scope;
	}

	private function bodyAt(Scope $scope): ?ClassMethod
	{
		foreach ($this->sources as $source) {
			$body = $source->bodyAt($scope);
			if ($body !== null) {
				return $body;
			}
		}

		return null;
	}

	/**
	 * The override keeping the read from being checked and whether it gave the container, as of
	 * ExistenceVerdict::overridden().
	 *
	 * @return array{string, bool}|null
	 */
	public function of(Expr $read, Scope $scope): ?array
	{
		$own = $this->by($read, $scope);
		if ($own !== null) {
			return [$own, false];
		}

		$receiver = self::receiverOf($read, $scope);
		$given = $receiver === null ? null : $this->given($receiver, $read, $scope);

		return $given === null || $given[1] === self::SUBCLASS ? null : [$given[0], true];
	}

	/**
	 * Why the container of a read may be another than the tree holds where only a subclass has the override giving it.
	 */
	public function subclassReasonOf(Expr $read, Scope $scope): ?string
	{
		$receiver = self::receiverOf($read, $scope);
		$given = $receiver === null ? null : $this->given($receiver, $read, $scope);

		return $given === null || $given[1] !== self::SUBCLASS ? null : OffsetGetOverride::subclassReason($given[0]);
	}

	/**
	 * @return self::DECLARED|self::REPLACED|null
	 */
	private function knownBy(Expr $read, Scope $scope): ?string
	{
		$declared = self::declaredReturn($read, $scope);
		if (
			$declared === null
			|| !TypeCombinator::removeNull($scope->getType($read))->isSuperTypeOf($declared)->yes()
		) {
			return null;
		}

		return $this->admitsChild($read, $declared, $scope) ? self::DECLARED : self::REPLACED;
	}

	/**
	 * The type an override declares for the component of a read where the tree's child is not of it.
	 */
	public function replacement(Expr $read, Scope $scope): ?Type
	{
		if ($this->by($read, $scope) === null) {
			return null;
		}

		$declared = self::declaredReturn($read, $scope);

		return $declared === null || $this->admitsChild($read, $declared, $scope) ? null : $declared;
	}

	/**
	 * The path of literal names a receiver reads from `$this` through components the tree holds, '' for `$this` itself.
	 */
	public function pathFromThis(Expr $receiver, Scope $scope): ?string
	{
		$path = ChildRead::pathFromThis($receiver, $scope);
		if ($path === null || $path === '') {
			return $path;
		}

		for ($read = $receiver; $read !== null; $read = self::receiverOf($read, $scope)) {
			if ($this->replacement($read, $scope) !== null) {
				return null;
			}
		}

		return $path;
	}

	/** The override the read itself runs, of the first class of its receiver that has one. */
	public function by(Expr $read, Scope $scope): ?string
	{
		foreach ($this->sources as $source) {
			$answer = $source->overrideOf($read, $scope);
			if ($answer !== null) {
				return $answer[1] ? null : $answer[0];
			}
		}

		foreach (self::runsOffsetGet($read) ? self::classesOf($read, $scope) : [] as $class) {
			$name = $class->getName();
			if (!array_key_exists($name, $this->methods)) {
				$this->methods[$name] = OffsetGetOverride::of($class);
			}

			if ($this->methods[$name] !== null) {
				return $this->methods[$name];
			}
		}

		return null;
	}

	/**
	 * Whether the read runs an override on an object of its receiver's class or of a subclass of it, which it may where
	 * no subclasses are known.
	 */
	public function mayRunOverride(Expr $read, Scope $scope): bool
	{
		return $this->finality === null
			|| $this->by($read, $scope) !== null
			|| $this->bySubclass($read, $scope) !== null;
	}

	/** Whether the read runs an override on objects of a subclass of its receiver's class only. */
	public function isOfSubclass(Expr $read, Scope $scope): bool
	{
		return $this->by($read, $scope) === null && $this->bySubclass($read, $scope) !== null;
	}

	/** The override the read runs on an object of a scanned subclass of its receiver's class. */
	private function bySubclass(Expr $read, Scope $scope): ?string
	{
		foreach ($this->sources as $source) {
			$answer = $source->overrideOf($read, $scope);
			if ($answer !== null) {
				return $answer[1] ? $answer[0] : null;
			}
		}

		if ($this->finality === null || !self::runsOffsetGet($read)) {
			return null;
		}

		foreach (self::classesOf($read, $scope) as $class) {
			$hierarchy = $this->finality->hierarchyOf($class, $scope->getFile(), $scope);
			foreach ($hierarchy === null ? [] : $hierarchy->getSubclasses() as $subclass) {
				if (isset($subclass['methods']['offsetget'])) {
					return $subclass['name'] . OffsetGetOverride::METHOD;
				}
			}
		}

		return null;
	}

	private static function runsOffsetGet(Expr $read): bool
	{
		return ChildRead::of($read) !== null && ChildRead::isByOffset($read);
	}

	/**
	 * @return list<ClassReflection>
	 */
	private static function classesOf(Expr $read, Scope $scope): array
	{
		$parts = ChildRead::of($read);

		return $parts === null ? [] : $scope->getType($parts[0])->getObjectClassReflections();
	}

	/**
	 * The container the value is read from, through the methods returning their receiver.
	 */
	private static function receiverOf(Expr $value, Scope $scope): ?Expr
	{
		$read = ChildRead::of($value);
		if ($read !== null) {
			return $read[0];
		}

		return $value instanceof MethodCall
			&& $scope->getType($value)->getObjectClassNames() === $scope->getType($value->var)->getObjectClassNames()
			? $value->var
			: null;
	}

	/**
	 * What the override declares to return for the name, null where that says no more than a component.
	 */
	private static function declaredReturn(Expr $read, Scope $scope): ?Type
	{
		$parts = ChildRead::of($read);
		if ($parts === null) {
			return null; // @codeCoverageIgnore only a read runs an override
		}

		$receiver = $scope->getType($parts[0]);
		if (count($receiver->getObjectClassNames()) !== 1) {
			return null;
		}

		$declared = TypeCombinator::removeNull(TypeUtils::resolveLateResolvableTypes(
			ParametersAcceptorSelector::selectFromArgs(
				$scope,
				[new Arg($parts[1])],
				$receiver->getMethod('offsetGet', $scope)->getVariants(),
			)->getReturnType(),
		));

		return $declared->isObject()->yes()
			&& !$declared->isSuperTypeOf(new ObjectType(IComponent::class))->yes()
			? $declared
			: null;
	}

	/** Whether the tree holds children under every name the read may have, all of the declared type. */
	private function admitsChild(Expr $read, Type $declared, Scope $scope): bool
	{
		$parts = ChildRead::of($read);
		$names = $parts === null ? [] : ComponentPath::offsetNames($scope->getType($parts[1]));
		if ($parts === null || $names === []) {
			return false;
		}

		$path = null;
		$classes = $scope->getType($parts[0])->getObjectClassNames();
		if ($scope->isInClass()) {
			$path = $this->pathFromThis($parts[0], $scope);
			$classes = $path === null ? $classes : [$scope->getClassReflection()->getName()];
		}

		foreach ($classes as $class) {
			foreach ($names as $name) {
				$answer = $this->children->childOf(
					$class,
					$path === null || $path === '' ? $name : $path . '-' . $name,
				);
				if ($answer === null || $answer->getPresence() === Certainty::NEVER) {
					return false;
				}

				$answer->track($scope);
				$types = [];
				foreach ($answer->getClasses() as $child) {
					$types[] = new ObjectType($child);
				}

				$children = TypeCombinator::union(...$types);
				if (!ReadNarrowing::knows($children) || !$declared->isSuperTypeOf($children)->yes()) {
					return false;
				}
			}
		}

		return $classes !== [];
	}

}
