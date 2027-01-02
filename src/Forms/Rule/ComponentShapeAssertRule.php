<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use function count;
use function str_replace;

/**
 * The assert counterpart of ComponentShapeDumpRule: reports a mismatch of the first argument's shape, rendered as
 * dumpComponent renders it, against the literal second argument.
 */
final class ComponentShapeAssertRule extends BaseDumpAssertRule
{

	private ComponentShapeDescriber $describer;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ComponentShapeDescriber $describer)
	{
		parent::__construct($guard, $enabled);
		$this->describer = $describer;
	}

	protected function functionName(): string
	{
		return 'oriphpstan\\nette\\forms\\testing\\assertcomponent';
	}

	protected function minArgs(): int
	{
		return 2;
	}

	protected function buildErrors(array $args, FuncCall $node, Scope $scope): array
	{
		$expectedStrings = $scope->getType($args[1]->value)->getConstantStrings();
		if (count($expectedStrings) !== 1) {
			return [];
		}

		$expected = str_replace("\r\n", "\n", $expectedStrings[0]->getValue());
		$maxDepth = ComponentShapeDescriber::intArg($args[2] ?? null, $scope);
		$formValues = ComponentShapeDescriber::boolArg($args[3] ?? null, $scope);

		$actual = $this->describer->describe($args[0]->value, $node, $scope, $maxDepth, $formValues);
		if ($actual === $expected) {
			return [];
		}

		return [
			$this->buildError(
				"Component shape does not match assertComponent() expectation.\n"
				. "expected:\n" . $expected . "\n"
				. "actual:\n" . $actual,
				'orisai.nette.forms.componentShapeAssert',
				$node,
			),
		];
	}

}
