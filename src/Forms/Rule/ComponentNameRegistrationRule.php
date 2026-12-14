<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\ComponentModel\Container as ComponentContainer;
use Nette\ComponentModel\IComponent;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ParametersAcceptor;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use function count;
use function sprintf;
use function strncmp;

/**
 * Reports a constant component name `Container::addComponent()` rejects, given to a container method with a `$name`
 * parameter that returns an `IComponent`.
 *
 * @implements Rule<MethodCall>
 */
final class ComponentNameRegistrationRule implements Rule
{

	private const NAME_PARAMETER = 'name';

	private bool $enabled;

	public function __construct(ConfigurationGuard $guard, bool $enabled)
	{
		$guard->validate();
		$this->enabled = $enabled;
	}

	public function getNodeType(): string
	{
		return MethodCall::class;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled || !$node->name instanceof Identifier || $node->isPartialFunctionApplication()) {
			return [];
		}

		$method = $node->name->toString();
		if (strncmp($method, 'add', 3) !== 0) {
			return [];
		}

		$callerType = $scope->getType($node->var);
		if (
			!(new ObjectType(ComponentContainer::class))->isSuperTypeOf($callerType)->yes()
			|| !$callerType->hasMethod($method)->yes()
		) {
			return [];
		}

		$variant = ParametersAcceptorSelector::selectFromArgs(
			$scope,
			$node->getArgs(),
			$callerType->getMethod($method, $scope)->getVariants(),
		);

		if (!(new ObjectType(IComponent::class))->isSuperTypeOf($variant->getReturnType())->yes()) {
			return [];
		}

		$argument = $this->nameArgument($node, $variant);
		if ($argument === null) {
			return [];
		}

		$constantStrings = $scope->getType($argument->value)->getConstantStrings();
		if (count($constantStrings) !== 1) {
			return [];
		}

		$name = $constantStrings[0]->getValue();
		if (ComponentPath::isValidRegistrationName($name)) {
			return [];
		}

		return [
			RuleErrorBuilder::message(sprintf(
				"Component name '%s' is rejected by Nette at registration: addComponent() accepts a "
				. 'non-empty name of [a-zA-Z0-9_] only, and throws otherwise.',
				$name,
			))
				->identifier('orisai.nette.forms.invalidComponentName')
				->build(),
		];
	}

	private function nameArgument(MethodCall $node, ParametersAcceptor $variant): ?Arg
	{
		$position = null;
		foreach ($variant->getParameters() as $index => $parameter) {
			if ($parameter->getName() === self::NAME_PARAMETER) {
				$position = $index;

				break;
			}
		}

		if ($position === null) {
			return null;
		}

		$cursor = 0;
		foreach ($node->getArgs() as $arg) {
			if ($arg->unpack) {
				// A spread makes every following position unknowable, so nothing about this call can be judged.
				return null;
			}

			if ($arg->name !== null) {
				if ($arg->name->toString() === self::NAME_PARAMETER) {
					return $arg;
				}

				continue;
			}

			if ($cursor === $position) {
				return $arg;
			}

			$cursor++;
		}

		return null;
	}

}
