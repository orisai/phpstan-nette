<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Catalog\Stub\ReadTypeTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\WriteTypeTag;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function strpos;

/**
 * Reports an `@orisai-nette-form-read-type` or `@orisai-nette-form-write-type` of a class the reader refuses where
 * written: a bound missing, naming an unknown class, or not containing the type.
 *
 * @implements Rule<InClassNode>
 */
final class FormTypeTagRule implements Rule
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
		return InClassNode::class;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$docComment = $node->getOriginalNode()->getDocComment();
		if (
			!$this->enabled
			|| $docComment === null
			|| strpos(
				$docComment->getText(),
				'@orisai-nette-form-',
			) === false
		) {
			return [];
		}

		$errors = [];
		foreach ([ReadTypeTag::Name, WriteTypeTag::Name] as $tagName) {
			$violation = $this->reader->typeTagViolation(
				$tagName,
				$docComment->getText(),
				$node->getClassReflection()->getName(),
			);
			if ($violation !== null) {
				$errors[] = RuleErrorBuilder::message($violation)
					->identifier('orisai.nette.forms.malformed')
					->build();
			}
		}

		return $errors;
	}

}
