<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Iterator;
use Nette\Application\UI\Component as UiComponent;
use Nette\ComponentModel\Container as ComponentModelContainer;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Container as FormsContainer;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Type\DynamicChildRead;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Inference\VisibleAdds;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use OriPhpstan\Nette\Forms\Type\FormReplicatorType;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use OriPhpstan\Nette\Support\NativeRead;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Type\ArrayType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\ErrorType;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\IterableType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use ReflectionNamedType;
use function array_key_exists;
use function count;
use function ltrim;
use function sprintf;
use function ucfirst;

final class ComponentModelAccessDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	private ContainerModel $model;

	/** @var array<string, string|null> */
	private array $declaredReturnTypeNames = [];

	private VisibleAdds $visible;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ContainerModel $model, VisibleAdds $visible)
	{
		$this->visible = $visible;
		// Validated on first use: PHPStan builds type extensions before the reflection provider knows the analysed paths.
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->model = $model;
	}

	public function getClass(): string
	{
		return ComponentModelContainer::class;
	}

	public function isMethodSupported(MethodReflection $methodReflection): bool
	{
		$this->guard->validate();

		$name = $methodReflection->getName();

		return $name === 'offsetGet'
			|| $name === 'getComponent'
			|| $name === 'getComponents'
			|| $name === 'getControls';
	}

	public function getTypeFromMethodCall(
		MethodReflection $methodReflection,
		MethodCall $methodCall,
		Scope $scope
	): ?Type
	{
		if (NativeRead::isAsked($scope)) {
			return null;
		}

		return $this->model->trackDependencies(
			$scope,
			fn (): ?Type => $this->getTypeFromMethodCallUntracked($methodReflection, $methodCall, $scope),
		);
	}

	private function getTypeFromMethodCallUntracked(
		MethodReflection $methodReflection,
		MethodCall $methodCall,
		Scope $scope
	): ?Type
	{
		$name = $methodReflection->getName();
		if ($name === 'getControls') {
			$controls = $this->enabled ? $this->model->resolveLeafControls($methodCall->var, $scope) : null;

			if ($controls === null) {
				return null;
			}

			// nette/forms 3.3 yields each control under its name (Iterables::repeatable()), keeping a numeric one a string.
			return $this->declaredReturnTypeName($methodReflection) === 'iterable'
				? new IterableType(new StringType(), $controls)
				: $this->declaredIterable($methodReflection, $controls);
		}

		if ($name === 'getComponents') {
			$filter = $this->immediateFilter($methodReflection, $methodCall, $scope);
			$rows = $this->enabled && $filter !== null
				? $this->replicatorComponents($methodReflection, $methodCall, $scope, $filter[0])
				: null;
			if ($rows !== null) {
				return $rows;
			}

			// The deep flag adds the descendants, which the union of the immediate children does not list.
			$children = $this->enabled && $filter !== null
				? $this->model->resolveImmediateChildren($methodCall->var, $scope)
				: null;
			$admitted = $children === null ? null : self::admitted(self::members($children), $filter[0]);
			if ($admitted !== null) {
				return $this->declaredIterable($methodReflection, $admitted);
			}

			if ($this->enabled && $filter !== null && $filter[0] !== null) {
				return $this->declaredIterable(
					$methodReflection,
					TypeCombinator::intersect($filter[0], new ObjectType(IComponent::class)),
				);
			}

			if ($methodCall->getArgs() !== []) {
				return null;
			}

			// nette/component-model 4 declares getComponents(): array, where phpstan-nette's Iterator stub does not apply and the
			// children would type as mixed.
			return $this->declaredReturnTypeName($methodReflection) === 'array'
				? $this->declaredIterable($methodReflection, new ObjectType(IComponent::class))
				: null;
		}

		if (!$this->enabled) {
			return null;
		}

		$dynamic = $this->dynamicRead($name, $methodCall, $scope);
		if ($dynamic !== null) {
			return $dynamic;
		}

		$receiverType = $scope->getType($methodCall->var);
		if ($receiverType instanceof FormShapeType) {
			$primary = $this->model->resolveFromFormShapeReceiver($receiverType, $methodCall, $scope);
			if ($primary !== null) {
				return self::withPresence(
					$receiverType,
					$name,
					$methodCall,
					$this->visible($primary, $receiverType, $methodCall, $scope) ?? $primary,
					$scope,
				);
			}
		}

		$ofEach = $this->childOfEach($name, $methodCall, $receiverType, $scope);
		if ($ofEach !== null) {
			return $ofEach;
		}

		$resolved = $this->model->resolveFromStore($methodCall, $scope);
		if ($resolved !== null) {
			$declared = self::factoriesReturn($receiverType, $methodCall, $scope);

			return $declared === null ? $resolved : self::withDeclaredOthers($resolved, $declared);
		}

		$fallback = $this->createComponentFallback($methodReflection, $methodCall, $scope);

		return $this->visible($fallback ?? new ObjectType(IComponent::class), $receiverType, $methodCall, $scope)
			?? $fallback;
	}

	/**
	 * The child of a receiver that is one of several forms, each known: that of any of them holding it.
	 *
	 * @return Type|null null where the receiver may be anything else, or a form may hold a child not known
	 */
	private function childOfEach(string $name, MethodCall $methodCall, Type $receiverType, Scope $scope): ?Type
	{
		if (!$receiverType instanceof UnionType) {
			return null;
		}

		$children = [];
		$missing = null;
		foreach ($receiverType->getTypes() as $form) {
			$child = $form instanceof FormShapeType
				? $this->model->resolveFromFormShapeReceiver($form, $methodCall, $scope)
				: null;
			if ($child === null || $child instanceof MixedType) {
				return null;
			}

			$child = self::withPresence($form, $name, $methodCall, $child, $scope);
			if ($child instanceof ErrorType) {
				$missing = $child;
			} else {
				$children[] = $child;
			}
		}

		return $children === [] ? $missing : TypeCombinator::union(...$children);
	}

	/**
	 * What getComponents() without the deep flag admits of the immediate children.
	 *
	 * @return array{ObjectType|null}|null a list holding the class filter or null for none; null where the call is deep, filters by a class the arguments do not name, or passes arguments component-model 4 throws on
	 */
	private function immediateFilter(MethodReflection $methodReflection, MethodCall $methodCall, Scope $scope): ?array
	{
		$args = $methodCall->getArgs();
		if (
			count($args) > 2
			|| (isset($args[0]) && !$scope->getType($args[0]->value)->isFalse()->yes())
			|| ($args !== [] && $this->declaredReturnTypeName($methodReflection) === 'array')
		) {
			return null;
		}

		if (!isset($args[1])) {
			return [null];
		}

		$filterType = $scope->getType($args[1]->value);
		if ($filterType->isNull()->yes()) {
			return [null];
		}

		$classes = $filterType->getConstantStrings();

		return count($classes) === 1 ? [new ObjectType($classes[0]->getValue())] : null;
	}

	/**
	 * The immediate children of a replicator, its rows and its own children, that the class filter admits (component-model 3;
	 * on 4 any argument throws).
	 */
	private function replicatorComponents(
		MethodReflection $methodReflection,
		MethodCall $methodCall,
		Scope $scope,
		?ObjectType $filter
	): ?Type
	{
		$receiverType = $scope->getType($methodCall->var);
		if ($receiverType instanceof FormReplicatorType) {
			$row = $receiverType->getOffsetValueType(new IntegerType());
			$own = $this->model->immediateChildrenOf($receiverType->getOwnFormShape());
		} else {
			$inner = $this->model->resolveReplicatorInnerShape($methodCall->var, $scope);
			$innerClass = $inner === null ? null : $inner->getClassName();
			if ($inner === null || $innerClass === null) {
				return null;
			}

			$row = new FormShapeType($innerClass, $inner);
			$own = null;
		}

		$admitted = self::admitted(
			[$row, ...($own === null ? [new ObjectType(IComponent::class)] : self::members($own))],
			$filter,
		);

		return $admitted === null ? null : $this->declaredIterable($methodReflection, $admitted);
	}

	/**
	 * @param list<Type> $candidates
	 */
	private static function admitted(array $candidates, ?ObjectType $filter): ?Type
	{
		$members = [];
		foreach ($candidates as $member) {
			if ($member instanceof NeverType) {
				continue;
			}

			if ($filter === null) {
				$members[] = $member;

				continue;
			}

			$admitted = $filter->isSuperTypeOf($member);
			if ($admitted->yes()) {
				$members[] = $member;
			} elseif ($admitted->maybe()) {
				$members[] = TypeCombinator::intersect($member, $filter);
			}
		}

		return $members === [] ? null : TypeCombinator::union(...$members);
	}

	/**
	 * The traced forms a factory returns, with each class its declared return names that is related to none of them: a
	 * component it may return instead.
	 */
	private static function withDeclaredOthers(Type $resolved, Type $declared): Type
	{
		$known = TypeCombinator::removeNull($resolved);
		if (!$known->isObject()->yes()) {
			return $resolved;
		}

		$others = [];
		foreach (self::members(TypeCombinator::removeNull($declared)) as $member) {
			if (
				$member->isObject()->yes()
				&& $member->isSuperTypeOf($known)->no()
				&& $known->isSuperTypeOf($member)->no()
			) {
				$others[] = $member;
			}
		}

		return $others === [] ? $resolved : TypeCombinator::union($resolved, ...$others);
	}

	/**
	 * @return list<Type>
	 */
	private static function members(Type $type): array
	{
		return $type instanceof UnionType ? $type->getTypes() : [$type];
	}

	/**
	 * The type of a child of a forms container the type leaves any component: what the add that certainly made it exist added.
	 */
	private function visible(Type $type, Type $receiverType, MethodCall $methodCall, Scope $scope): ?Type
	{
		$args = $methodCall->getArgs();
		$component = new ObjectType(IComponent::class);
		if (
			!isset($args[0])
			|| !$component->equals(TypeCombinator::removeNull($type))
			|| !(new ObjectType(FormsContainer::class))->isSuperTypeOf($receiverType)->yes()
		) {
			return null;
		}

		$names = ComponentPath::argumentNames($methodCall, $scope);
		$visible = count($names) === 1
			? $this->visible->typeOf($methodCall, $methodCall->var, $names[0], $receiverType, $scope)
			: null;

		return $visible === null || !TypeCombinator::containsNull($type) ? $visible : TypeCombinator::addNull($visible);
	}

	/**
	 * `getComponent('x', false)` of a child the shape holds on some paths only is null on the others.
	 */
	private static function withPresence(
		FormShapeType $receiverType,
		string $method,
		MethodCall $methodCall,
		Type $type,
		Scope $scope
	): Type
	{
		$args = $methodCall->getArgs();
		if (
			$method !== 'getComponent'
			|| !isset($args[0], $args[1])
			|| $scope->getType($args[1]->value)->isTrue()->yes()
			|| $type instanceof ErrorType
		) {
			return $type;
		}

		$names = $scope->getType($args[0]->value)->getConstantStrings();
		if (count($names) !== 1) {
			return $type;
		}

		return ShapePath::hasDefinitePath($receiverType->getFormShape(), ComponentPath::split($names[0]->getValue()))
			? TypeCombinator::removeNull($type)
			: TypeCombinator::addNull($type);
	}

	private function dynamicRead(string $method, MethodCall $methodCall, Scope $scope): ?Type
	{
		$args = $methodCall->getArgs();
		if (!isset($args[0])) {
			return null;
		}

		return DynamicChildRead::type(
			$scope->getType($methodCall->var),
			$scope->getType($args[0]->value),
			$method,
			$method !== 'getComponent' || !isset($args[1]) || $scope->getType($args[1]->value)->isTrue()->yes(),
			$scope,
		);
	}

	private function declaredIterable(MethodReflection $methodReflection, Type $value): ?Type
	{
		$key = TypeCombinator::union(new IntegerType(), new StringType());

		switch ($this->declaredReturnTypeName($methodReflection)) {
			case 'array':
				return new ArrayType($key, $value);
			case 'iterable':
				return new IterableType($key, $value);
			case Iterator::class:
				return new GenericObjectType(Iterator::class, [$key, $value]);
			default:
				return null;
		}
	}

	private function declaredReturnTypeName(MethodReflection $methodReflection): ?string
	{
		$class = $methodReflection->getDeclaringClass();
		$key = $class->getName() . '::' . $methodReflection->getName();
		if (!array_key_exists($key, $this->declaredReturnTypeNames)) {
			$returnType = $class->getNativeReflection()->getMethod($methodReflection->getName())->getReturnType();
			$this->declaredReturnTypeNames[$key] = $returnType instanceof ReflectionNamedType
				? ltrim($returnType->getName(), '\\')
				: null;
		}

		return $this->declaredReturnTypeNames[$key];
	}

	private function createComponentFallback(
		MethodReflection $methodReflection,
		MethodCall $methodCall,
		Scope $scope
	): ?Type
	{
		$name = $methodReflection->getName();
		$calledOnType = $scope->getType($methodCall->var);

		$isUiComponent = (new ObjectType(UiComponent::class))
			->isSuperTypeOf($calledOnType)->yes();

		if ($name === 'offsetGet' && !$isUiComponent) {
			return null;
		}

		$defaultType = $calledOnType->getMethod('createComponent', $scope)->getVariants()[0]->getReturnType();

		if ($name === 'offsetGet') {
			$defaultType = TypeCombinator::remove($defaultType, new NullType());
			if ($defaultType->isSuperTypeOf(new ObjectType(IComponent::class))->yes()) {
				$defaultType = new MixedType(false, new NullType());
			}
		} else {
			// Mirrors array access: an absent or unknown child is IComponent, nullable only without the throwing default.
			if ($defaultType->isSuperTypeOf(new ObjectType(IComponent::class))->yes()) {
				$defaultType = TypeCombinator::union(new ObjectType(IComponent::class), new NullType());
			}

			$throw = true;
			$throwArgs = $methodCall->getArgs();
			if (isset($throwArgs[1])) {
				$throwType = $scope->getType($throwArgs[1]->value);
				if (!$throwType->isTrue()->yes()) {
					$throw = false;
				}
			}

			if ($throw) {
				$defaultType = TypeCombinator::remove($defaultType, new NullType());
			}
		}

		return self::factoriesReturn($calledOnType, $methodCall, $scope) ?? $defaultType;
	}

	/**
	 * What the `createComponent<Name>()` factories of the names declare.
	 *
	 * @return Type|null null where a name has none
	 */
	private static function factoriesReturn(Type $calledOnType, MethodCall $methodCall, Scope $scope): ?Type
	{
		$names = ComponentPath::argumentNames($methodCall, $scope);
		if ($names === []) {
			return null;
		}

		$types = [];
		foreach ($names as $componentName) {
			$createName = sprintf('createComponent%s', ucfirst($componentName));
			if (!$calledOnType->hasMethod($createName)->yes()) {
				return null;
			}

			$method = $calledOnType->getMethod($createName, $scope);
			$types[] = ParametersAcceptorSelector::selectFromArgs(
				$scope,
				[new Arg(new String_($componentName))],
				$method->getVariants(),
			)->getReturnType();
		}

		return TypeCombinator::union(...$types);
	}

}
