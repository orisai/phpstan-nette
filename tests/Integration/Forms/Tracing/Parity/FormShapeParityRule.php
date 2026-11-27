<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Parity;

use Nette\Forms\Container;
use Nette\Forms\Controls\Button;
use OriPhpstan\Nette\Forms\Index\IndexShapeResolver;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\ShapePrecision;
use OriPhpstan\Nette\Forms\Shapes\ShapeSelection;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use function lcfirst;
use function ltrim;
use function str_replace;
use function strlen;
use function strncmp;
use function substr;

/**
 * Reports, for every form builder (`createComponent<Name>()`) and every method parameter a form is handed, the shape
 * the old engine gives against the traced one and which of them a read takes (ShapePrecision), for FormShapeParityTest.
 *
 * @implements Rule<InClassMethodNode>
 */
final class FormShapeParityRule implements Rule
{

	public const PREFIX = 'FORMPARITY';

	private IndexShapeResolver $old;

	private FormShapes $traced;

	private ShapePrecision $precision;

	public function __construct(IndexShapeResolver $old, FormShapes $traced, ReflectionProvider $reflectionProvider)
	{
		$this->old = $old;
		$this->traced = $traced;
		$this->precision = new ShapePrecision($reflectionProvider);
	}

	public function getNodeType(): string
	{
		return InClassMethodNode::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		$class = $scope->getClassReflection();
		if ($class === null || $class->isAnonymous()) {
			return [];
		}

		$method = $node->getMethodReflection()->getName();
		$owner = $class->getName();
		$this->old->bindScope($scope);
		$errors = [];
		if (strncmp($method, 'createComponent', 15) === 0 && strlen($method) > 15) {
			$name = lcfirst(substr($method, 15));
			$old = $this->old->classComponentShape($owner, $name);
			$new = $this->traced->shapeOf($owner, $name);
			if ($old !== null || $new->getShape() !== null) {
				$errors[] = $this->line('builder', $method, $old, $new->getShape());
			}
		}

		foreach ($node->getMethodReflection()->getVariants()[0]->getParameters() as $index => $parameter) {
			if ($index === 0 && (new ObjectType(Button::class))->isSuperTypeOf($parameter->getType())->yes()) {
				$old = $this->old->resolveButtonHandlerForm($owner, $method);
				$new = $this->traced->buttonForm($owner, $method);
				if ($old !== null || $new->getShape() !== null) {
					$errors[] = $this->line('button', $method, $old, $new->getShape());
				}
			}

			if (!(new ObjectType(Container::class))->isSuperTypeOf($parameter->getType())->yes()) {
				continue;
			}

			$oldClass = $this->old->resolveMethodParamClass($owner, $method, $index);
			$traced = $this->traced->handlerParam($owner, $method, $index)->getShape();
			$newClass = ShapeSelection::tracedClassOf($traced);
			if ($oldClass !== null || $newClass !== null) {
				$errors[] = $this->line(
					'class#' . $index,
					$method,
					$oldClass === null ? null : FormShape::empty(ltrim($oldClass, '\\')),
					$newClass === null ? null : FormShape::empty($newClass),
				);
			}

			$old = $this->old->resolveMethodParam($owner, $method, $index);
			$new = $this->traced->handlerParam($owner, $method, $index);
			if ($old !== null || $new->getShape() !== null) {
				$errors[] = $this->line('handler#' . $index, $method, $old, $new->getShape());
			}
		}

		return $errors;
	}

	private function line(string $kind, string $method, ?FormShape $old, ?FormShape $new): IdentifierRuleError
	{
		$verdict = $old === null
			? ShapePrecision::TRACED
			: ($new === null ? ShapePrecision::INDEXED : $this->precision->compare(
				$new,
				$old,
			));

		return RuleErrorBuilder::message(
			self::PREFIX . '|' . $kind . '|' . $method . '|' . $verdict . '|' . self::described($old) . '|'
				. self::described($new),
		)->identifier('tests.formParity')->build();
	}

	private static function described(?FormShape $shape): string
	{
		return $shape === null ? '-' : str_replace('|', '¦', ParityShapes::describe($shape));
	}

}
