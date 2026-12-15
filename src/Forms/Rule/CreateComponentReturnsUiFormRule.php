<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;
use function strncmp;

/**
 * Reports a createComponent*() method returning a Nette\Forms\Form that is not a Nette\Application\UI\Form, which
 * lacks the signal handling and presenter wiring only UI\Form has.
 *
 * @implements Rule<ClassMethod>
 */
final class CreateComponentReturnsUiFormRule implements Rule
{

	private const FORMS_FORM = 'Nette\Forms\Form';

	private const UI_FORM = 'Nette\Application\UI\Form';

	private bool $enabled;

	public function __construct(ConfigurationGuard $guard, bool $enabled)
	{
		$guard->validate();
		$this->enabled = $enabled;
	}

	public function getNodeType(): string
	{
		return ClassMethod::class;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled) {
			return [];
		}

		$methodName = $node->name->toString();
		if (strncmp($methodName, 'createComponent', 15) !== 0) {
			return [];
		}

		if (!$scope->isInClass()) {
			return []; // @codeCoverageIgnore PHPStan analyses a class method in its class
		}

		$returnType = $scope->getClassReflection()
			->getNativeMethod($methodName)
			->getVariants()[0]
			->getReturnType();

		if (!$this->isFormsFormButNotUiForm($returnType)) {
			return [];
		}

		return [
			RuleErrorBuilder::message(
				$methodName . '() returns ' . $returnType->describe(VerbosityLevel::typeOnly())
					. ', which is a Nette\Forms\Form but not a Nette\Application\UI\Form.',
			)
				->tip(
					'Presenter-attached forms must extend Nette\Application\UI\Form so that signal handling and'
					. ' submission work.',
				)
				->identifier('orisai.nette.forms.createComponentNonUiForm')
				->line($node->getStartLine())
				->build(),
		];
	}

	private function isFormsFormButNotUiForm(Type $returnType): bool
	{
		$formsForm = new ObjectType(self::FORMS_FORM);
		if (!$formsForm->isSuperTypeOf($returnType)->yes()) {
			return false;
		}

		return !(new ObjectType(self::UI_FORM))->isSuperTypeOf($returnType)->yes();
	}

}
