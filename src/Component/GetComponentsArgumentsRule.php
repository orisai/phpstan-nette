<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use Nette\ComponentModel\Container;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use function sprintf;

// nette/component-model 4 (the getComponents(): array release) throws DeprecatedException when the first argument (the
// recursive flag) or the second (a filter type) is truthy, as 3.x read them.

/**
 * @implements Rule<MethodCall>
 */
final class GetComponentsArgumentsRule implements Rule
{

	private const IDENTIFIER = 'orisai.nette.component.getComponentsArguments';

	private const POSSIBLY_IDENTIFIER = 'orisai.nette.component.possiblyGetComponentsArguments';

	private const ARGUMENTS = [
		['a recursive flag', 'Use getComponentTree() instead.'],
		['a filter type', 'Filter the components yourself.'],
	];

	private bool $enabled;

	private ?bool $throws = null;

	public function __construct(ConfigurationGuard $guard, bool $enabled)
	{
		$guard->validate();
		$this->enabled = $enabled;
	}

	public function getNodeType(): string
	{
		return MethodCall::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (
			!$this->enabled
			|| !$node->name instanceof Identifier
			|| $node->name->toLowerString() !== 'getcomponents'
			|| $node->isPartialFunctionApplication()
			|| $node->getArgs() === []
			|| !(new ObjectType(Container::class))->isSuperTypeOf($scope->getType($node->var))->yes()
			|| !$this->argumentsThrow($scope)
		) {
			return [];
		}

		$errors = [];
		foreach ($node->getArgs() as $position => $arg) {
			$meaning = self::ARGUMENTS[$position] ?? null;
			$truthy = $scope->getType($arg->value)->toBoolean();
			if ($meaning === null || $arg->name !== null || $arg->unpack || $truthy->isFalse()->yes()) {
				continue;
			}

			$errors[] = RuleErrorBuilder::message(sprintf(
				'Call to %s::getComponents() with %s %s.',
				Container::class,
				$meaning[0],
				$truthy->isTrue()->yes() ? 'throws' : 'may throw',
			))
				->identifier($truthy->isTrue()->yes() ? self::IDENTIFIER : self::POSSIBLY_IDENTIFIER)
				->tip($meaning[1])
				->build();
		}

		return $errors;
	}

	private function argumentsThrow(Scope $scope): bool
	{
		if ($this->throws === null) {
			$this->throws = false;
			$method = (new ObjectType(Container::class))->getMethod('getComponents', $scope);
			foreach ($method->getVariants() as $variant) {
				$this->throws = $variant->getNativeReturnType()->isArray()->yes();
			}
		}

		return $this->throws;
	}

}
