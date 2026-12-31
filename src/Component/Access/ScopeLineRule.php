<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\Rule;
use function strpos;

/**
 * Sends the `@orisai-nette-component-scope` lines of a class, and those it is there to use as a subclass, to the end of
 * the run (UnusedScopeTagRule); reports nothing itself.
 *
 * @implements Rule<InClassNode>
 */
final class ScopeLineRule implements Rule
{

	private bool $enabled;

	private ComponentTagChecks $checks;

	private ScopeUses $uses;

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		ComponentTagChecks $checks,
		ScopeUses $uses
	)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->checks = $checks;
		$this->uses = $uses;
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
		if (!$this->enabled) {
			return [];
		}

		$class = $node->getClassReflection();
		$this->uses->noteSubclass($class);
		$this->uses->emit($scope);

		$docComment = $node->getOriginalNode()->getDocComment();
		if ($docComment === null || strpos($docComment->getText(), ScopeTag::Name) === false) {
			return [];
		}

		$lines = [];
		foreach ($this->checks->linesInEffect($docComment->getText(), $class) as [$operands]) {
			$lines[] = $operands;
		}

		if ($lines !== []) {
			$scope->emitCollectedData(
				ScopeLineCollector::class,
				SentText::encode([$class->getName(), $node->getStartLine(), $lines]),
			);
		}

		return [];
	}

}
