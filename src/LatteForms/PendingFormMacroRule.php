<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\Rule;

/**
 * @implements Rule<FileNode>
 */
// The references of a template whose absence only the adds of every file decide, sent per template file to the end of
// the run (PendingFormMacroCollector), so the rule PHPStan runs on every run (LatteFormsRule) judges no adds: the
// template is analysed again where its pairing changes (the pairing's files are its dependencies, as for the macro
// typing), and the judgement runs again where the collected adds of any file change.
final class PendingFormMacroRule implements Rule
{

	private FormMacroCollector $collector;

	private FormPairing $pairing;

	private LatteUniverse $universe;

	private ChildExistence $existence;

	private bool $enabled;

	public function __construct(
		ConfigurationGuard $guard,
		FormMacroCollector $collector,
		FormPairing $pairing,
		LatteUniverse $universe,
		ChildExistence $existence
	)
	{
		$this->collector = $collector;
		$this->pairing = $pairing;
		$this->universe = $universe;
		$this->existence = $existence;
		$this->enabled = $guard->isBridgeEnabled() && $guard->isLatteDiscoveryEnabled();
	}

	public function getNodeType(): string
	{
		return FileNode::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled || !TemplatePath::is($scope->getFile())) {
			return [];
		}

		$relPath = $this->universe->relativePath($scope->getFile());
		$pending = $this->pairing->trackDependencies($scope, fn (): array => $this->pending($relPath));
		foreach ($pending as $entry) {
			foreach ($entry[4] as [$renderer, , $class]) {
				$this->existence->profile($renderer, $scope);
				$this->existence->profile($class, $scope);
			}

			$scope->emitCollectedData(PendingFormMacroCollector::class, $entry);
		}

		return [];
	}

	/**
	 * @return list<array{int, string, string, list<string>, list<array{string, string, string}>}>
	 */
	private function pending(string $relPath): array
	{
		$pending = [];
		foreach ($this->collector->sitesFor($relPath) as $site) {
			$formName = $site->getFormName();
			if ($formName === null) {
				continue;
			}

			$forms = null;
			foreach ($site->getReferences() as $reference) {
				$name = $reference->getName();
				if (
					$name === null
					|| $reference->isGuarded()
					|| $reference->getContainerPath() !== []
					|| $reference->getDynamicNames() !== []
				) {
					continue;
				}

				if ($forms === null) {
					$forms = $this->pairing->hasUnresolvedRenderer($relPath, $formName)
						? []
						: $this->pairing->formsFor($relPath, $formName);
				}

				$absence = $forms === [] ? null : AbsenceJoin::of($forms, [], $name, true);
				if ($absence === null || $absence[1] === []) {
					continue;
				}

				$pending[] = [$reference->getLine(), $formName, LatteFormsRule::dottedPath([], $name), ...$absence];
			}
		}

		return $pending;
	}

}
