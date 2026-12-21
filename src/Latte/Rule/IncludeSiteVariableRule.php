<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function ksort;
use function sprintf;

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

	public function __construct(LatteUniverse $universe)
	{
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
		foreach ($node->get(IncludeSiteVariableCollector::class) as $entries) {
			foreach ($entries as $nodeEntries) {
				foreach ($nodeEntries as [$includer, $line, $target, $name, $template, $readLine]) {
					$key = sprintf("%s\0%09d\0%s\0%s", $includer, $line, $target, $name);
					$read = sprintf("%s\0%09d", $template, $readLine);
					if (!isset($reads[$key]) || $read < $reads[$key][4]) {
						$reads[$key] = [$includer, $line, $target, $name, $read, $template, $readLine];
					}
				}
			}
		}

		ksort($reads);
		$errors = [];
		foreach ($reads as [$includer, $line, $target, $name, , $template, $readLine]) {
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
				->tip(sprintf("'%s' reads it on line %d without checking that it exists.", $template, $readLine))
				->file($file)
				->line($line)
				->build();
		}

		return $errors;
	}

}
