<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Parity;

use Nette\Forms\Container;
use OriPhpstan\Nette\Forms\Index\IndexShapeResolver;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\ShapePrecision;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use function str_replace;

/**
 * Reports, for every property of a class that may hold a form (`prop:`), the shape the old engine gives against the
 * traced one, for FormShapeParityTest.
 *
 * @implements Rule<InClassNode>
 */
final class RootFormParityRule implements Rule
{

	private IndexShapeResolver $old;

	private FormShapes $traced;

	private ShapePrecision $precision;

	private ReflectionProvider $reflectionProvider;

	public function __construct(IndexShapeResolver $old, FormShapes $traced, ReflectionProvider $reflectionProvider)
	{
		$this->old = $old;
		$this->traced = $traced;
		$this->precision = new ShapePrecision($reflectionProvider);
		$this->reflectionProvider = $reflectionProvider;
	}

	public function getNodeType(): string
	{
		return InClassNode::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		$class = $node->getClassReflection();
		if ($class->isAnonymous() || $class->isInterface() || $class->isTrait()) {
			return [];
		}

		$this->old->bindScope($scope);
		$errors = [];
		$container = new ObjectType(Container::class);
		foreach ($class->getNativeReflection()->getProperties() as $property) {
			if ($property->isStatic() || $property->getDeclaringClass()->getName() !== $class->getName()) {
				continue;
			}

			$declared = $class->getNativeProperty($property->getName())->getReadableType();
			$classes = $declared->getObjectClassNames();
			$mayHold = $classes === [];
			foreach ($classes as $held) {
				$mayHold = $mayHold || ($this->reflectionProvider->hasClass($held)
					&& $container->isSuperTypeOf(new ObjectType($held))->yes());
			}

			if (!$mayHold) {
				continue;
			}

			$old = $this->old->classPropertyFormShape($class->getName(), $property->getName());
			$new = $this->traced->property($class->getName(), $property->getName())->getShape();
			if ($old !== null || $new !== null) {
				$errors[] = $this->line('property$' . $property->getName(), $old, $new, $node->getStartLine());
			}
		}

		return $errors;
	}

	private function line(string $kind, ?FormShape $old, ?FormShape $new, int $line): IdentifierRuleError
	{
		$verdict = $old === null
			? ShapePrecision::TRACED
			: ($new === null ? ShapePrecision::INDEXED : $this->precision->compare($new, $old));

		return RuleErrorBuilder::message(
			FormShapeParityRule::PREFIX . '|' . $kind . '|-|' . $verdict . '|' . self::described($old) . '|'
				. self::described($new),
		)->identifier('tests.formParity')->line($line)->build();
	}

	private static function described(?FormShape $shape): string
	{
		return $shape === null ? '-' : str_replace('|', '¦', ParityShapes::describe($shape));
	}

}
