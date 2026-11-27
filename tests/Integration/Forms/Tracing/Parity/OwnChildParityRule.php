<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Parity;

use Nette\Forms\Container;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\ShapePrecision;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports, for every literal read `$this['x']` in a container class (the form its constructor builds, `ctor:`), the
 * class the old engine types it as against the class of the child the traced form holds once constructed, for
 * FormShapeParityTest.
 *
 * @implements Rule<ArrayDimFetch>
 */
final class OwnChildParityRule implements Rule
{

	private FormShapes $traced;

	private ShapePrecision $precision;

	public function __construct(FormShapes $traced, ReflectionProvider $reflectionProvider)
	{
		$this->traced = $traced;
		$this->precision = new ShapePrecision($reflectionProvider);
	}

	public function getNodeType(): string
	{
		return ArrayDimFetch::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		$class = $scope->getClassReflection();
		if (
			!$node->var instanceof Variable
			|| $node->var->name !== 'this'
			|| !$node->dim instanceof String_
			|| $class === null
			|| $class->isAnonymous()
			|| !$class->is(Container::class)
		) {
			return [];
		}

		$name = $node->dim->value;
		$classes = $scope->getType($node)->getObjectClassNames();
		$old = $classes === [] ? null : $classes[0];
		$traced = $this->traced->shapeOf($class->getName(), '')->getShape();
		$new = null;
		if ($traced !== null) {
			$slots = $traced->getSlots();
			$containers = $traced->getContainers();
			$new = isset($containers[$name])
				? $containers[$name]->getClassName()
				: (isset($slots[$name]) ? $slots[$name]->getControlClass() : null);
		}

		if ($new === null && ($old === null || $old === 'Nette\ComponentModel\IComponent')) {
			return [];
		}

		$verdict = $old === null
			? ShapePrecision::TRACED
			: ($new === null ? ShapePrecision::INDEXED : (
				$new === $old ? ShapePrecision::EQUAL : (
					$this->precision->classAtLeastAsPrecise(
						$new,
						$old,
					) ? ShapePrecision::TRACED : ShapePrecision::INDEXED
				)
			));

		return [
			RuleErrorBuilder::message(
				FormShapeParityRule::PREFIX . '|own$' . $name . '|-|' . $verdict . '|'
					. ($old === null ? '-' : ParityShapes::describe(FormShape::empty($old))) . '|'
					. ($new === null ? '-' : ParityShapes::describe(FormShape::empty($new))),
			)->identifier('tests.formParity')->line($node->getStartLine())->build(),
		];
	}

}
