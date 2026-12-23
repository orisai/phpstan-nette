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
 * Sends the references of a template whose absence only the adds of every file decide to the end of the run, per
 * template file.
 *
 * @implements Rule<FileNode>
 */
final class PendingFormMacroRule implements Rule
{

	private OpenForms $openForms;

	private FormPairing $pairing;

	private ReferenceJudge $judge;

	private LatteUniverse $universe;

	private ChildExistence $existence;

	private bool $enabled;

	public function __construct(
		ConfigurationGuard $guard,
		OpenForms $openForms,
		FormPairing $pairing,
		MacroSuitability $suitability,
		LatteUniverse $universe,
		ChildExistence $existence
	)
	{
		$this->openForms = $openForms;
		$this->pairing = $pairing;
		$this->judge = new ReferenceJudge($pairing, new MacroVerdict($suitability));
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
	 * @return list<array{0: int, 1: string, 2: string, 3: list<string>, 4: list<array{string, string, string}>, 5?: array{string, string, string, bool, bool}}>
	 */
	private function pending(string $relPath): array
	{
		$pending = [];
		foreach ($this->openForms->openingsOf($relPath) as $opening) {
			foreach ($opening['references'] as $reference) {
				if ($reference->getDynamicNames() !== []) {
					continue;
				}

				foreach ($this->judge->judge($relPath, $opening['opened'], $reference, null) as $outcome) {
					if (
						$outcome['kind'] !== ReferenceJudge::PENDING
						|| $outcome['others'] !== []
						|| $outcome['chosenAtRuntime']
					) {
						continue;
					}

					$name = (string) $reference->getName();
					$entry = [
						$reference->getLine(),
						$outcome['formName'],
						LatteFormsRule::dottedPath([], $name),
						$outcome['renderers'],
						$outcome['questions'],
					];
					if ($outcome['override'] !== null) {
						$entry[] = [$name, ...$outcome['override']];
					}

					$pending[] = $entry;
				}
			}
		}

		return $pending;
	}

}
