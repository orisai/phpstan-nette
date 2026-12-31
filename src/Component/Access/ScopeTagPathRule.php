<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\ExistencePendingJudgement;
use OriPhpstan\Nette\Component\PendingExistenceCollector;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Support\Tag\TagOperands;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function implode;
use function sprintf;
use function strpos;

/**
 * Asks whether the class holds a component at the path of each `@orisai-nette-component-scope` line that adds none; the
 * end of the run answers, as other code may add it (ExistencePendingJudgement).
 *
 * @implements Rule<InClassNode>
 */
final class ScopeTagPathRule implements Rule
{

	private ChildExistence $existence;

	private bool $enabled;

	public function __construct(ConfigurationGuard $guard, ChildExistence $existence, bool $enabled)
	{
		$guard->validate();
		$this->existence = $existence;
		$this->enabled = $enabled;
	}

	public function getNodeType(): string
	{
		return InClassNode::class;
	}

	/**
	 * @param InClassNode $node
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$docComment = $node->getOriginalNode()->getDocComment();
		if (
			!$this->enabled
			|| $docComment === null
			|| strpos($docComment->getText(), ScopeTag::Name) === false
		) {
			return [];
		}

		$class = $node->getClassReflection();
		if ($class->isInterface() || !$class->is(IContainer::class)) {
			return [];
		}

		foreach (TagOperands::all(ScopeTag::Name, $docComment->getText()) as $operands) {
			$line = ScopeTag::violation($operands) === null ? ScopeTag::line($operands, null) : null;
			if ($line === null || $line->getPath() === [] || $line->allows(Action::ADD)) {
				continue;
			}

			$path = implode('-', $line->getPath());
			[$reasons, $tip] = $this->existence->openness($class->getName(), $path, $scope);
			$partial = $this->existence->partial($class->getName(), $path, $reasons, $scope, $tip);
			if ($partial !== null) {
				$scope->emitCollectedData(PendingExistenceCollector::class, SentText::encode([
					ExistencePendingJudgement::TAG,
					$path,
					$class->getDisplayName(),
					$node->getStartLine(),
					[$partial],
					$operands,
				]));
			}
		}

		return [];
	}

	/**
	 * @return RuleErrorBuilder<IdentifierRuleError>
	 */
	public static function error(string $path, string $class, string $operands): RuleErrorBuilder
	{
		return RuleErrorBuilder::message(
			sprintf("%s %s has no effect, %s has no component '%s'.", ScopeTag::Name, $operands, $class, $path),
		)->identifier('orisai.nette.component.unknownTagPath');
	}

}
