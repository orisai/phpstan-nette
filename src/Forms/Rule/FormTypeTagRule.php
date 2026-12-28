<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Catalog\Stub\ChoiceOpenTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Catalog\Stub\ReadTypeTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\WriteTypeTag;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\VerbosityLevel;
use function sprintf;
use function strpos;

/**
 * Reports a type or choice tag of a class the reader refuses where written (a type missing or unknown, a bound not
 * containing it) and a read type its choice tags contradict.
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
		$text = $docComment->getText();
		$class = $node->getClassReflection()->getName();
		$violations = [$this->reader->choiceViolation($text, $class)];
		foreach ([ReadTypeTag::Name, WriteTypeTag::Name, ChoiceOpenTag::Name] as $tagName) {
			$violations[] = $this->reader->typeTagViolation($tagName, $text, $class);
		}

		foreach ($violations as $violation) {
			if ($violation !== null) {
				$errors[] = RuleErrorBuilder::message($violation)
					->identifier('orisai.nette.forms.malformed')
					->build();
			}
		}

		$contradiction = $this->reader->choiceContradiction($node->getClassReflection());
		if ($contradiction !== null) {
			$errors[] = RuleErrorBuilder::message(sprintf(
				'%s on %s declares %s, but its choice tags read %s.',
				ReadTypeTag::Name,
				$node->getClassReflection()->getName(),
				$contradiction[0]->describe(VerbosityLevel::precise()),
				$contradiction[1]->describe(VerbosityLevel::precise()),
			))
				->identifier('orisai.nette.forms.choiceTypeContradiction')
				->tip(
					'The control reads what @orisai-nette-form-choice declares, own or inherited. Declare the keys there and'
					. ' drop the read type.',
				)
				->build();
		}

		return $errors;
	}

}
