<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\DeadCode;

use Nette\Application\Attributes\Parameter;
use Nette\Application\Attributes\Persistent;
use Nette\Application\Attributes\TemplateVariable;
use Nette\Application\UI\Component;
use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\Dic\Inject\ContainerInjections;
use OriPhpstan\Nette\Dic\Inject\InjectAnswer;
use OriPhpstan\Nette\Dic\Inject\InjectionValueExtension;
use OriPhpstan\Nette\Dic\Inject\InjectMembers;
use OriPhpstan\Nette\NetteTracing\SmartObjectEvents;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionProperty;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\TypeCombinator;
use ShipMonk\PHPStan\DeadCode\Enum\AccessType;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassPropertyUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;
use function assert;
use function preg_match;
use function strtolower;

// Properties Nette reads or writes where shipmonk/dead-code-detector does not look: an event `$x->onClick(…)` reads the
// `$onClick` property through SmartObject::__call(); nette/application loads and saves persistent parameters
// (`@persistent`, #[Persistent]), loads #[Parameter] properties and copies a presenter's #[TemplateVariable] properties
// into its template; nette/di writes inject properties (#[Inject], `@inject`) and calls inject methods where the compiled
// containers do (ContainerInjections).
final class FrameworkUsageProvider implements MemberUsageProvider
{

	// ComponentReflection::parseAnnotation() of nette/application 3.1 – 3.3.
	private const PERSISTENT_ANNOTATION = '#[\s*]@persistent(?:\(\s*([^)]*)\s*\)|\s|$)#';

	private ContainerInjections $injections;

	public function __construct(ContainerInjections $injections)
	{
		$this->injections = $injections;
	}

	/**
	 * @return list<ClassPropertyUsage|ClassMethodUsage>
	 */
	public function getUsages(Node $node, Scope $scope): array
	{
		if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
			return $this->eventReads($node, $scope);
		}

		if ($node instanceof InClassNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
			return $this->frameworkAccesses($node->getClassReflection(), $scope);
		}

		return [];
	}

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 * @return list<ClassPropertyUsage>
	 */
	private function eventReads(Node $call, Scope $scope): array
	{
		if (!$call->name instanceof Identifier) {
			return [];
		}

		$name = $call->name->toString();
		if ($name < 'onA' || $name >= 'on_') {
			return [];
		}

		$usages = [];
		foreach (TypeCombinator::removeNull($scope->getType($call->var))->getObjectClassReflections() as $class) {
			if (SmartObjectEvents::isEventOf($class->getNativeReflection(), $name)) {
				$usages[] = new ClassPropertyUsage(
					UsageOrigin::createRegular($call, $scope),
					new ClassPropertyRef($class->getName(), $name, !$class->isFinalByKeyword()),
					AccessType::READ,
				);
			}
		}

		return $usages;
	}

	/**
	 * @return list<ClassPropertyUsage|ClassMethodUsage>
	 */
	private function frameworkAccesses(ClassReflection $class, Scope $scope): array
	{
		$component = $class->is(Component::class);
		$presenter = $class->is(Presenter::class);
		$injections = $this->injectionsOf($class, $scope);
		$usages = [];
		foreach ($class->getNativeReflection()->getProperties() as $property) {
			if (
				$property->getDeclaringClass()->getName() !== $class->getName()
				|| !$property->isPublic()
				|| $property->isStatic()
			) {
				continue;
			}

			$name = $property->getName();
			if ($component && self::isPersistent($property)) {
				$usages[] = $this->usage($class, $name, false, 'Persistent parameter saved by Nette');
				$usages[] = $this->usage($class, $name, true, 'Persistent parameter loaded by Nette');
			} elseif ($component && self::hasAttribute($property, Parameter::class)) {
				$usages[] = $this->usage($class, $name, true, 'Parameter loaded by Nette');
			}

			if ($presenter && self::hasAttribute($property, TemplateVariable::class)) {
				$usages[] = $this->usage($class, $name, false, 'Template variable copied by Nette');
			}

			if (
				InjectMembers::isProperty($class->getNativeProperty($name), $name)
				&& ($injections === null || $injections->isInjected('$' . $name))
			) {
				$usages[] = $this->usage($class, $name, true, 'Injected by Nette DI');
			}
		}

		if ($injections !== null) {
			foreach ($class->getNativeReflection()->getMethods() as $method) {
				if (
					$method->getDeclaringClass()->getName() === $class->getName()
					&& InjectMembers::isMethod($method)
					&& ($injections->isJudged() || $injections->isReachedByCallInjects())
					&& $injections->isInjected(strtolower($method->getName()))
				) {
					$usages[] = new ClassMethodUsage(
						UsageOrigin::createVirtual($this, VirtualUsageData::withNote('Injected by Nette DI')),
						new ClassMethodRef($class->getName(), $method->getName(), false),
					);
				}
			}
		}

		return $usages;
	}

	// What the compiled containers inject into objects of the class, where a container loader is configured and the class
	// has inject members; the file depends on the answer.
	private function injectionsOf(ClassReflection $class, Scope $scope): ?InjectAnswer
	{
		if (!$this->injections->isActive() || !InjectMembers::has($class)) {
			return null;
		}

		// shipmonk's collector passes its own analysis scope through under the plain Scope type.
		assert($scope instanceof DependencyTracker);
		$scope->trackValueDependency(InjectionValueExtension::class, $class->getName());

		return $this->injections->answerFor($class->getName());
	}

	public static function isPersistent(ReflectionProperty $property): bool
	{
		return self::hasAttribute($property, Persistent::class)
			|| preg_match(self::PERSISTENT_ANNOTATION, (string) $property->getDocComment()) === 1;
	}

	private static function hasAttribute(ReflectionProperty $property, string $attribute): bool
	{
		foreach ($property->getAttributes() as $found) {
			if ($found->getName() === $attribute) {
				return true;
			}
		}

		return false;
	}

	private function usage(ClassReflection $class, string $name, bool $write, string $note): ClassPropertyUsage
	{
		return new ClassPropertyUsage(
			UsageOrigin::createVirtual($this, VirtualUsageData::withNote($note)),
			new ClassPropertyRef($class->getName(), $name, false),
			$write ? AccessType::WRITE : AccessType::READ,
		);
	}

}
