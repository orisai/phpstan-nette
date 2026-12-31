<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Trace\Support\FileReplacement;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function ksort;
use function sprintf;
use function strcmp;

/**
 * Reports at an include site each variable it leaves out that the template it reaches reads without a check of its
 * existence, while another way reaching the template provides it.
 *
 * @implements Rule<CollectedDataNode>
 */
final class IncludeSiteVariableRule implements Rule
{

	public const MISSING = 'orisai.nette.latte.includeMissingVariable';

	private LatteUniverse $universe;

	private FileReplacement $replacement;

	public function __construct(
		LatteUniverse $universe,
		?FileReplacement $replacement = null
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
		$this->universe = $universe;
	}

	public function getNodeType(): string
	{
		return CollectedDataNode::class;
	}

	/**
	 * @param CollectedDataNode $node
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$reads = [];
		foreach (SentText::decode($node->get(IncludeSiteVariableCollector::class)) as $entries) {
			foreach ($entries as $nodeEntries) {
				foreach ($nodeEntries as [$includer, $line, $target, $name, $template]) {
					$key = sprintf("%s\0%09d\0%s\0%s", $includer, $line, $target, $name);
					if (!isset($reads[$key]) || strcmp($template, $reads[$key][4]) < 0) {
						$reads[$key] = [$includer, $line, $target, $name, $template];
					}
				}
			}
		}

		ksort($reads);
		$errors = [];
		foreach ($reads as [$includer, $line, $target, $name, $template]) {
			$file = $this->universe->absolutePath($includer);
			if (!$this->universe->contains($file)) {
				continue;
			}

			$errors[] = RuleErrorBuilder::message(sprintf(
				"Include target '%s' requires variable \$%s that is not provided.",
				$target,
				$name,
			))
				->identifier(self::MISSING)
				->tip(sprintf("'%s' reads it without checking that it exists.", $template))
				->file($this->replacement->toProject($file))
				->line($line)
				->build();
		}

		return $errors;
	}

}
