<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\Rule;
use function array_column;

/**
 * Sends the references of a template whose absence only the adds of every file decide to the end of the run, per
 * template file.
 *
 * @phpstan-import-type TagKey from TagOrder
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

			$scope->emitCollectedData(PendingFormMacroCollector::class, SentText::encode($entry));
		}

		return [];
	}

	/**
	 * @return list<array{0: int, 1: string, 2: string, 3: list<string>, 4: list<array{string, string, string}>, 5: array{string, string, string, bool, bool}|null, 6: TagKey|null}>
	 */
	private function pending(string $relPath): array
	{
		$pending = [];
		$openings = $this->openForms->openingsOf($relPath);
		$order = new TagOrder(array_column($openings, 'references'));
		foreach ($openings as $opening) {
			foreach ($opening['references'] as $reference) {
				if ($reference->getDynamicNames() !== []) {
					continue;
				}

				foreach ($this->judge->judge($relPath, $opening['opened'], $reference, null) as $outcome) {
					if (!ReferenceJudge::isPending($outcome)) {
						continue;
					}

					$name = (string) $reference->getName();
					$override = $this->judge->overrideOf($relPath, $opening['opened'], $reference, null);
					$pending[] = [
						$reference->getLine(),
						$outcome['formName'],
						LatteFormsRule::dottedPath([], $name),
						$outcome['renderers'],
						$outcome['questions'],
						$override === null ? null : [$name, ...$override],
						$order->keyOf($reference),
					];
				}
			}
		}

		return $pending;
	}

}
