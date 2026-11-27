<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Parity;

use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\ShapePrecision;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function is_string;
use function str_replace;

/**
 * Reports, for every local of a method the old engine's in-file walk types as a form (at its first such read), the
 * body's shape the old engine gives against the traced one where the body is left, for FormShapeParityTest.
 *
 * @implements Rule<Variable>
 */
final class LocalFormParityRule implements Rule
{

	private FormShapes $traced;

	private ShapePrecision $precision;

	/** @var array<string, true> */
	private array $reported = [];

	public function __construct(FormShapes $traced, ReflectionProvider $reflectionProvider)
	{
		$this->traced = $traced;
		$this->precision = new ShapePrecision($reflectionProvider);
	}

	public function getNodeType(): string
	{
		return Variable::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		$class = $scope->getClassReflection();
		$function = $scope->getFunction();
		if (
			!is_string($node->name)
			|| $node->name === 'this'
			|| $class === null
			|| $class->isAnonymous()
			|| !$function instanceof MethodReflection
		) {
			return [];
		}

		$key = $scope->getFile() . "\0" . $class->getName() . "\0" . $function->getName() . "\0" . $node->name;
		if (isset($this->reported[$key])) {
			return [];
		}

		$type = $scope->getType($node);
		if (!$type instanceof FormShapeType) {
			return [];
		}

		$this->reported[$key] = true;
		$old = $type->getFormShape();
		$new = $this->traced->local($class->getName(), $function->getName(), $node->name, $node->getStartFilePos())
			->getLeft();
		$verdict = $new === null ? ShapePrecision::INDEXED : $this->precision->compare($new, $old);

		return [
			RuleErrorBuilder::message(
				FormShapeParityRule::PREFIX . '|local$' . $node->name . '|' . $function->getName() . '|' . $verdict . '|'
					. str_replace('|', '¦', ParityShapes::describe($old)) . '|'
					. ($new === null ? '-' : str_replace('|', '¦', ParityShapes::describe($new))),
			)->identifier('tests.formParity')->line($node->getStartLine())->build(),
		];
	}

}
