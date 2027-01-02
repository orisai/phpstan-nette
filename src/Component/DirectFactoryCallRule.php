<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use Nette\ComponentModel\Container;
use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Node\MethodCallableNode;
use PHPStan\Node\StaticMethodCallableNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function count;
use function sprintf;
use function strcasecmp;

/**
 * @implements MultipleNodeTypesRule<Expr>
 */
final class DirectFactoryCallRule implements MultipleNodeTypesRule
{

	private const IDENTIFIER = 'orisai.nette.component.directFactoryCall';

	private ReflectionProvider $reflectionProvider;

	private bool $enabled;

	public function __construct(ConfigurationGuard $guard, ReflectionProvider $reflectionProvider, bool $enabled)
	{
		$guard->validate();
		$this->reflectionProvider = $reflectionProvider;
		$this->enabled = $enabled;
	}

	public function getNodeType(): string
	{
		return Expr::class; // @codeCoverageIgnore PHPStan dispatches a MultipleNodeTypesRule by getNodeTypes()
	}

	public function getNodeTypes(): array
	{
		return [MethodCall::class, StaticCall::class, MethodCallableNode::class, StaticMethodCallableNode::class, Array_::class];
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if ($node instanceof MethodCallableNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
			$node = $node->getOriginalNode();
		} elseif ($node instanceof StaticMethodCallableNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
			$node = $node->getOriginalNode();
		}

		if (!$this->enabled || $this->addedExplicitly($node, $scope) || self::inLazyRead($scope)) {
			return [];
		}

		if ($node instanceof Array_) {
			return $this->callableArray($node, $scope);
		}

		if (!($node instanceof MethodCall || $node instanceof StaticCall) || !$node->name instanceof Identifier) {
			return [];
		}

		$method = $node->name->toString();
		$childName = ContainerLazyRead::childNameOfFactory($method);
		if ($childName === null) {
			return [];
		}

		if ($node instanceof StaticCall) {
			if (!$node->class instanceof Name) {
				return [];
			}

			$special = $node->class->toLowerString();
			if ($special === 'parent' && $this->isOverrideOf($scope, $method)) {
				return [];
			}

			$classes = $this->staticReceiver($node->class, $scope);
		} else {
			$classes = $this->receiverClasses($scope->getType($node->var));
		}

		return $this->report(
			$classes,
			$method,
			$childName,
			!$node->isPartialFunctionApplication() || $node->getAttribute(
				DirectFactoryCallVisitor::CalledInPlace,
			) === true,
		);
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function callableArray(Array_ $node, Scope $scope): array
	{
		if (
			count($node->items) !== 2
			|| $node->getAttribute(DirectFactoryCallVisitor::OnlyChecked) === true
		) {
			return [];
		}

		[$object, $method] = $node->items;
		if (
			$object->key !== null
			|| $method->key !== null
			|| $object->byRef
			|| $method->byRef
			|| $object->unpack
			|| $method->unpack
		) {
			return [];
		}

		$names = $scope->getType($method->value)->getConstantStrings();
		if (count($names) !== 1) {
			return [];
		}

		$childName = ContainerLazyRead::childNameOfFactory($names[0]->getValue());
		if ($childName === null || !$scope->getType($node)->isCallable()->yes()) {
			return [];
		}

		return $this->report(
			$this->receiverClasses($scope->getType($object->value)),
			$names[0]->getValue(),
			$childName,
			false,
		);
	}

	private function addedExplicitly(Node $node, Scope $scope): bool
	{
		$receiver = $node->getAttribute(DirectFactoryCallVisitor::AddedTo);

		return $receiver instanceof Expr
			&& !(new ObjectType(IContainer::class))->isSuperTypeOf($scope->getType($receiver))->no();
	}

	/**
	 * Whether the scope is an override of createComponent(), the lazy read's own dispatch: what it returns is added
	 * under the name read.
	 */
	private static function inLazyRead(Scope $scope): bool
	{
		$function = $scope->getFunction();

		return $function !== null
			&& $scope->isInClass()
			&& strcasecmp($function->getName(), ContainerLazyRead::FACTORY_PREFIX) === 0;
	}

	private function isOverrideOf(Scope $scope, string $method): bool
	{
		$function = $scope->getFunction();

		return $function !== null && $scope->isInClass() && strcasecmp($function->getName(), $method) === 0;
	}

	/**
	 * @return list<ClassReflection>
	 */
	private function staticReceiver(Name $class, Scope $scope): array
	{
		$special = $class->toLowerString();
		if ($special === 'self' || $special === 'static' || $special === 'parent') {
			if (!$scope->isInClass()) {
				return [];
			}

			$reflection = $scope->getClassReflection();
			if ($special === 'parent') {
				$reflection = $reflection->getParentClass();
			}

			return $reflection === null ? [] : [$reflection];
		}

		$name = $scope->resolveName($class);

		return $this->reflectionProvider->hasClass($name) ? [$this->reflectionProvider->getClass($name)] : [];
	}

	/**
	 * @return list<ClassReflection>
	 */
	private function receiverClasses(Type $type): array
	{
		return $type->getObjectClassReflections();
	}

	/**
	 * @param list<ClassReflection> $classes
	 * @return list<IdentifierRuleError>
	 */
	private function report(array $classes, string $method, string $childName, bool $isCalled): array
	{
		if ($classes === []) {
			return [];
		}

		foreach ($classes as $class) {
			if (
				!$class->is(Container::class)
				|| ContainerLazyRead::factoryOf($class->getNativeReflection(), $childName) !== Certainty::HAPPENS
				|| !$class->hasNativeMethod($method)
				|| (new ObjectType(IComponent::class))->isSuperTypeOf(
					$class->getNativeMethod($method)->getVariants()[0]->getReturnType(),
				)->no()
			) {
				return [];
			}
		}

		$owner = count($classes) === 1 ? $classes[0]->getDisplayName() : 'the container';
		$method = $classes[0]->getNativeReflection()->getMethod($method)->getName();

		return [
			RuleErrorBuilder::message(sprintf(
				$isCalled
					? "Call to %s() creates a component %s does not hold; reading component '%s' creates another one."
					: "Calling the callable of %s() creates a component %s does not hold; reading component '%s' creates another one.",
				$method,
				$owner,
				$childName,
			))
				->identifier(self::IDENTIFIER)
				->tip(sprintf(
					"Read the component instead: \$this['%s'] or getComponent('%s').",
					$childName,
					$childName,
				))
				->build(),
		];
	}

}
