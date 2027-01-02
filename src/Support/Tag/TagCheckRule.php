<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use OriPhpstan\Trace\Support\TagViolation;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use function strpos;

/**
 * Reports a tag of the library of an unknown name, one written where nothing reads it or more than once, and one that
 * does not parse.
 *
 * @implements MultipleNodeTypesRule<Node>
 */
final class TagCheckRule implements MultipleNodeTypesRule
{

	private TagCheck $check;

	public function __construct(TagCheck $check)
	{
		$this->check = $check;
	}

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore PHPStan dispatches a MultipleNodeTypesRule by getNodeTypes()
	}

	public function getNodeTypes(): array
	{
		return [FileNode::class, InClassNode::class, ClassMethod::class];
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		// @phpstan-ignore phpstanApi.instanceofAssumption
		if ($node instanceof FileNode) {
			$errors = [];
			foreach ($this->check->ofFile($scope->getFile(), $node->getNodes()) as [$line, $violation]) {
				$errors[] = self::error($violation, $line);
			}

			return $errors;
		}

		$class = $scope->getClassReflection();
		// @phpstan-ignore phpstanApi.instanceofAssumption
		$docComment = ($node instanceof InClassNode ? $node->getOriginalNode() : $node)->getDocComment();
		if ($class === null || $docComment === null || strpos($docComment->getText(), TagCheck::Prefix) === false) {
			return [];
		}

		$violations = [];
		if (!$node instanceof ClassMethod) {
			$violations = $this->check->ofClass($docComment->getText(), $class, $scope);
		} elseif ($class->hasNativeMethod($node->name->toString())) {
			$violations = $this->check->ofMethod(
				$docComment->getText(),
				$class,
				$class->getNativeMethod($node->name->toString()),
				false,
			);
		}

		$errors = [];
		foreach ($violations as $violation) {
			$errors[] = self::error($violation, $node->getStartLine());
		}

		return $errors;
	}

	private static function error(TagViolation $violation, int $line): IdentifierRuleError
	{
		$builder = RuleErrorBuilder::message($violation->getMessage())
			->identifier($violation->getIdentifier())
			->line($line);
		$tip = $violation->getTip();

		return ($tip === null ? $builder : $builder->tip($tip))->build();
	}

}
