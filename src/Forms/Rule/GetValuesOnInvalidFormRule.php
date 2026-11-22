<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\Forms\Container;
use Nette\InvalidStateException;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Component\FormValidatedTypeSpecifyingExtension;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use function array_diff;
use function array_keys;
use function implode;
use function in_array;
use function sprintf;

/**
 * @implements Rule<MethodCall>
 */
final class GetValuesOnInvalidFormRule implements Rule
{

	private const ADVICE = 'Use getUntrustedValues(), which reads the values as they are.';

	private bool $enabled;

	private ContainerModel $model;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ContainerModel $model)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->model = $model;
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
			|| $node->name->toLowerString() !== 'getvalues'
			|| $node->isPartialFunctionApplication()
			|| !(new ObjectType(Container::class))->isSuperTypeOf($scope->getType($node->var))->yes()
		) {
			return [];
		}

		if ($this->model->isRuleCallbackContext($node, $scope)) {
			return [
				RuleErrorBuilder::message(sprintf('getValues() always throws %s here.', InvalidStateException::class))
					->identifier('orisai.nette.forms.getValuesDuringValidation')
					->tip(
						'Nette runs this callback while it validates the form, when getValues() is not allowed. ' . self::ADVICE,
					)
					->build(),
			];
		}

		$receiver = $scope->getType($node->var);
		$hasErrors = $scope->getType(FormValidatedTypeSpecifyingExtension::hasErrorsOf($node->var));
		if ($hasErrors->isFalse()->yes() || ($receiver instanceof FormShapeType && $receiver->isValidated())) {
			return [];
		}

		$event = $this->model->enclosingEventName($node, $scope);
		$registrations = $event !== null ? [$event => []] : $this->model->handlerMethodRegistrations($scope);
		$events = array_keys($registrations);
		if (!in_array('onError', $events, true) && !in_array('onValidate', $events, true)) {
			return [];
		}

		$invalid = $hasErrors->isTrue()->yes();
		if ($events === ['onError'] || $invalid) {
			return [
				RuleErrorBuilder::message('getValues() always warns here: the form is not valid.')
					->identifier('orisai.nette.forms.getValuesInvalidForm')
					->tip(
						($invalid
							? 'The condition proves the form has errors, and getValues()'
							: 'Nette calls an onError handler for an invalid form, and getValues() then')
						. ' triggers a warning and returns the values the rules did not convert. ' . self::ADVICE,
					)
					->build(),
			];
		}

		if (array_diff($events, ['onError', 'onValidate']) === [] || !in_array('onError', $events, true)) {
			$why = 'Where an onValidate handler runs for a form whose controls failed their rules';
		} else {
			$where = [];
			foreach ($registrations['onError'] as $method) {
				$where[] = $scope->getClassReflection() !== null
					? $scope->getClassReflection()->getName() . '::' . $method . '()'
					: $method . '()';
			}

			$why = sprintf('The method is also an onError handler (registered in %s); there', implode(', ', $where));
		}

		return [
			RuleErrorBuilder::message('getValues() may warn here: the form may not be valid.')
				->identifier('orisai.nette.forms.possiblyGetValuesInvalidForm')
				->tip(sprintf(
					'%s, getValues() triggers a warning and returns the values the rules did not convert. A condition on $form->isValid() or $form->hasErrors() decides it. %s',
					$why,
					self::ADVICE,
				))
				->build(),
		];
	}

}
