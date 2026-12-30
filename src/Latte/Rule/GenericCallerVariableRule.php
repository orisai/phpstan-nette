<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Latte\Bridge\Callers\MethodCallIndex;
use OriPhpstan\Nette\Latte\Bridge\RenderContextSelection;
use OriPhpstan\Nette\Support\SentText;
use OriPhpstan\Trace\Support\FileReplacement;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function file_get_contents;
use function ksort;
use function serialize;
use function sprintf;
use function substr_count;

/**
 * Reports at a render passing a template to a method rendering what its callers pass each variable the template
 * reads that the render does not assign, or only may.
 *
 * @implements Rule<CollectedDataNode>
 */
final class GenericCallerVariableRule implements Rule
{

	public const UNDEFINED = 'orisai.nette.latte.callerUndefinedVariable';

	public const POSSIBLY_UNDEFINED = 'orisai.nette.latte.callerPossiblyUndefinedVariable';

	private MethodCallIndex $index;

	private FileReplacement $replacement;

	public function __construct(
		MethodCallIndex $index,
		?FileReplacement $replacement = null
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
		$this->index = $index;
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
		$lacking = [];
		foreach (SentText::decode($node->get(GenericCallerVariableCollector::class)) as $entries) {
			foreach ($entries as $nodeEntries) {
				foreach ($nodeEntries as $entry) {
					$lacking[serialize($entry)] = $entry;
				}
			}
		}

		ksort($lacking);
		$errors = [];
		$lines = [];
		foreach ($lacking as [$site, $caller, $method, $template, $name, $reason]) {
			$location = $this->index->locationOf($site);
			if ($location === null) {
				continue; // @codeCoverageIgnore a site only stale result-cached collected data holds
			}

			[$file, $position] = $location;
			$contents = $lines[$file] ??= (string) file_get_contents($file);
			$builder = $reason === null
				? RuleErrorBuilder::message(
					sprintf('Variable $%s is not defined when this call renders %s.', $name, $template),
				)
				->identifier(self::UNDEFINED)
				->tip(sprintf(
					'%s renders the template with what its callers assign, and %s does not assign it.',
					$method,
					$caller,
				))
				: RuleErrorBuilder::message(sprintf(
					'Variable $%s might not be defined when this call renders %s.',
					$name,
					$template,
				))
				->identifier(self::POSSIBLY_UNDEFINED)
				->tip(
					sprintf('%s assigns it only %s.', $caller, RenderContextSelection::reasonFor($caller, $reason)),
				);
			$errors[] = $builder
				->file($this->replacement->toProject($file))
				->line(substr_count($contents, "\n", 0, $position) + 1)
				->build();
		}

		return $errors;
	}

}
