<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Support\AiLog;
use Nette\ComponentModel\IComponent;
use OriPhpstan\Nette\Component\Adds\ComponentTypes;
use OriPhpstan\Trace\Support\TestCode;
use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_values;
use function assert;
use function strtolower;

/**
 * Every argument of an analysed file's calls proved to be a component, or an element of which may be one, by the callee
 * and the position of its parameter: what an untyped parameter removing or adding from its value is given.
 *
 * @phpstan-import-type Argument from ComponentRemovals
 *
 * @implements Collector<CallLike, non-empty-list<Argument>>
 */
final class ComponentArgumentCollector implements Collector
{

	private bool $enabled;

	private TestCode $testCode;

	private ReflectionProvider $reflectionProvider;

	public function __construct(
		bool $forms,
		bool $component,
		TestCode $testCode,
		ReflectionProvider $reflectionProvider
	)
	{
		$this->enabled = $forms || $component;
		$this->testCode = $testCode;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function getNodeType(): string
	{
		return CallLike::class;
	}

	/**
	 * @param CallLike $node
	 * @return non-empty-list<Argument>|null
	 */
	public function processNode(Node $node, Scope $scope): ?array
	{
		if (AiLog::skips('adds')) {
			return null;
		}

		if (
			!$this->enabled
			|| $node->isFirstClassCallable()
			|| $node->getRawArgs() === []
			|| $this->testCode->isExcluded($scope->getFile())
		) {
			return null;
		}

		$arguments = [];
		foreach (self::callees($node, $scope, $this->reflectionProvider) as [$class, $callee, $parameters]) {
			foreach (array_values($node->getArgs()) as $position => $arg) {
				if ($arg->unpack) {
					break;
				}

				$type = TypeCombinator::removeNull($scope->getType($arg->value));
				$component = $type->isObject()->yes() && (new ObjectType(IComponent::class))->isSuperTypeOf(
					$type,
				)->yes();
				$elements = $component ? null : self::elementComponents($type);
				$deeper = !$component
					&& $elements === null
					&& ComponentTypes::mayContainComponent($type, $this->reflectionProvider);
				if (!$component && $elements === null && !$deeper) {
					continue;
				}

				$at = $arg->name === null ? $position : self::positionOf($parameters, $arg->name->toString());
				$parameter = $at === null ? null : $parameters[$at] ?? null;
				if ($parameter === null || $parameter->isVariadic()) {
					continue;
				}

				$argument = [
					$class,
					$callee,
					$at,
					ComponentRemovals::describe($elements ?? $type, $this->reflectionProvider),
					$node->getStartLine(),
				];
				if ($elements !== null) {
					$argument[5] = true;
				}

				if ($deeper) {
					$argument[3] = null;
					$argument[5] = true;
					$argument[6] = true;
				}

				$arguments[] = $argument;
				if ($component) {
					// An element of a component is a child of it, of any class.
					$child = $argument;
					$child[3] = ComponentRemovals::describe(
						new ObjectType(IComponent::class),
						$this->reflectionProvider,
					);
					$child[5] = false;
					$arguments[] = $child;
				}
			}
		}

		return $arguments === [] ? null : $arguments;
	}

	/**
	 * The components an element of an array or an iterable may be (its value type's component part, one level deep); an
	 * array of values of no declared type is data.
	 */
	private static function elementComponents(Type $type): ?Type
	{
		if ($type->isIterable()->no()) {
			return null;
		}

		$value = $type->getIterableValueType();
		if ($value instanceof MixedType) {
			return null;
		}

		$elements = TypeCombinator::intersect($value, new ObjectType(IComponent::class));

		return $elements instanceof NeverType ? null : $elements;
	}

	/**
	 * @return list<array{string|null, string, list<ParameterReflection>, string|null}> the methods and functions a call
	 *   runs: the declaring class, the name, both lowercase, the parameters and the file
	 */
	public static function callees(CallLike $node, Scope $scope, ReflectionProvider $reflectionProvider): array
	{
		if ($node instanceof FuncCall) {
			if (!$node->name instanceof Name || !$reflectionProvider->hasFunction($node->name, $scope)) {
				return [];
			}

			$function = $reflectionProvider->getFunction($node->name, $scope);

			return [[
				null,
				strtolower($function->getName()),
				self::parameters($function),
				$function->getFileName(),
			]];
		}

		if ($node instanceof New_) {
			if (!$node->class instanceof Name) {
				return [];
			}

			$classes = [$scope->resolveName($node->class)];
			$method = '__construct';
		} elseif ($node instanceof StaticCall) {
			if (!$node->class instanceof Name || !$node->name instanceof Identifier) {
				return [];
			}

			$classes = [$scope->resolveName($node->class)];
			$method = $node->name->toString();
		} else {
			assert($node instanceof MethodCall || $node instanceof NullsafeMethodCall);
			if (!$node->name instanceof Identifier) {
				return [];
			}

			$classes = $scope->getType($node->var)->getObjectClassNames();
			$method = $node->name->toString();
		}

		$callees = [];
		foreach ($classes as $className) {
			if (!$reflectionProvider->hasClass($className)) {
				continue;
			}

			$class = $reflectionProvider->getClass($className);
			if (!$class->hasMethod($method)) {
				continue;
			}

			$reflection = $class->getMethod($method, $scope);
			$callees[] = [
				strtolower($reflection->getDeclaringClass()->getName()),
				strtolower($reflection->getName()),
				self::parameters($reflection),
				$reflection->getDeclaringClass()->getFileName(),
			];
		}

		return $callees;
	}

	/**
	 * @param ExtendedMethodReflection|FunctionReflection $callee
	 * @return list<ParameterReflection>
	 */
	private static function parameters($callee): array
	{
		return $callee->getVariants()[0]->getParameters();
	}

	/**
	 * @param list<ParameterReflection> $parameters
	 */
	private static function positionOf(array $parameters, string $name): ?int
	{
		foreach ($parameters as $position => $parameter) {
			if ($parameter->getName() === $name) {
				return $position;
			}
		}

		return null;
	}

}
