<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports every `@orisai-nette-form-adds` occurrence the reader refused, on any function-like, so a tag is either honoured by the
 * model or reported here, never both and never neither.
 *
 * @implements Rule<FunctionLike>
 */
final class FormAddsAnnotationRule implements Rule
{

	private bool $enabled;

	private ControlAnnotationValueTypeReader $reader;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ControlAnnotationValueTypeReader $reader)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->reader = $reader;
	}

	public function getNodeType(): string
	{
		return FunctionLike::class;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		return $this->reader->trackDependencies($scope, fn (): array => $this->processNodeUntracked($node, $scope));
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function processNodeUntracked(FunctionLike $node, Scope $scope): array
	{
		if (!$this->enabled) {
			return [];
		}

		$docComment = $node->getDocComment();
		$text = $docComment === null ? null : $docComment->getText();
		if (!$this->reader->declaresAdds($text)) {
			return [];
		}

		$classReflection = $scope->isInClass() ? $scope->getClassReflection() : null;
		if (!$node instanceof ClassMethod || $classReflection === null) {
			return [
				RuleErrorBuilder::message(
					ControlAnnotationValueTypeReader::ADDS_TAG_NAME . ' is only valid on a method declared on a '
						. 'Nette\Forms\Container subclass, and this is not a method of one.',
				)
					->identifier('orisai.nette.forms.outsideContainer')
					->line($node->getStartLine())
					->build(),
			];
		}

		$methodName = $node->name->toString();
		if (!$classReflection->hasNativeMethod($methodName)) {
			return []; // @codeCoverageIgnore PHPStan analyses only the trait methods the using class keeps
		}

		$errors = [];
		foreach (
			$this->reader->addsViolationsForMethod(
				$text,
				$classReflection->getNativeMethod($methodName),
				!$classReflection->isTrait(),
			) as $violation
		) {
			$builder = RuleErrorBuilder::message($violation->getMessage())
				->identifier($violation->getIdentifier())
				->line($node->getStartLine());
			$tip = $violation->getTip();
			if ($tip !== null) {
				$builder->tip($tip);
			}

			$errors[] = $builder->build();
		}

		return $errors;
	}

}
