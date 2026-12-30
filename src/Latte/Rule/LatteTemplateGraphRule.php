<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Includes\TemplateTypeChecker;
use OriPhpstan\Nette\Support\SentText;
use OriPhpstan\Trace\Support\RerunValueExtension;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports orphanTemplate, templateMissing, templateTypeMismatch and templateTypeRequired from the merged collected
 * data of every analysed file, so a warm run answers from the project as it is.
 *
 * @implements Rule<CollectedDataNode>
 */
final class LatteTemplateGraphRule implements Rule
{

	private TemplateTypeChecker $checker;

	private bool $enabled;

	private bool $discoveryStoreEnabled;

	public function __construct(ConfigurationGuard $guard, TemplateTypeChecker $checker)
	{
		$guard->validate();
		$this->checker = $checker;
		$this->enabled = $guard->isLatteEnabled();
		$this->discoveryStoreEnabled = $guard->isLatteDiscoveryEnabled();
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
		if (!$this->enabled || !$this->discoveryStoreEnabled) {
			return [];
		}

		$scope->trackValueDependency(RerunValueExtension::class, self::class);

		$errors = [];
		foreach ($this->checker->checkAggregate(
			$this->analysedTemplates($node),
			$this->templateTypeDeclarations($node),
			$this->conventionNameSites($node),
		) as $finding) {
			$diagnostic = $finding['diagnostic'];

			$builder = RuleErrorBuilder::message($diagnostic->getMessage())
				->identifier($diagnostic->getIdentifier())
				->file($finding['file'])
				->line($diagnostic->getLatteLine());

			$tip = $diagnostic->getTip();
			if ($tip !== null) {
				$builder->tip($tip);
			}

			$errors[] = $builder->build();
		}

		return $errors;
	}

	/**
	 * The analysed templates, never the whole universe: a template nobody asked to analyse gains no finding.
	 *
	 * @return list<string>
	 */
	private function analysedTemplates(CollectedDataNode $node): array
	{
		$templates = [];
		foreach (SentText::decode($node->get(LatteAnalyzedFileMarkerCollector::class)) as $perFile) {
			foreach ($perFile as $relPath) {
				$templates[] = $relPath;
			}
		}

		return $templates;
	}

	/**
	 * @return list<array{path: string, class: string|null, line: int}>
	 */
	private function templateTypeDeclarations(CollectedDataNode $node): array
	{
		$declarations = [];
		foreach (SentText::decode($node->get(LatteTemplateTypeDeclarationCollector::class)) as $perFile) {
			foreach ($perFile as $declaration) {
				$declarations[] = $declaration;
			}
		}

		return $declarations;
	}

	/**
	 * @return list<array{class: string, name: string}>
	 */
	private function conventionNameSites(CollectedDataNode $node): array
	{
		$sites = [];
		foreach (SentText::decode($node->get(LatteConventionNameCollector::class)) as $perFile) {
			foreach ($perFile as $perCall) {
				foreach ($perCall as $site) {
					$sites[] = $site;
				}
			}
		}

		return $sites;
	}

}
