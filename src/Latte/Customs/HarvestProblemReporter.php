<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Customs;

use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use function implode;

/**
 * Reports the harvest problems once, on the first template of the sorted analysed universe.
 */
final class HarvestProblemReporter
{

	public const IDENTIFIER = 'orisai.nette.latte.customsHarvest';

	private CustomsHarvester $harvester;

	private LatteUniverse $universe;

	public function __construct(CustomsHarvester $harvester, LatteUniverse $universe)
	{
		$this->harvester = $harvester;
		$this->universe = $universe;
	}

	/**
	 * @return list<Diagnostic>
	 */
	public function diagnosticsFor(string $relativePath): array
	{
		$message = $this->messageFor($relativePath);
		if ($message === null) {
			return [];
		}

		return [new Diagnostic(
			self::IDENTIFIER,
			$message,
			1,
			'Its files are left out of the harvest salt, so edits there do not invalidate the analysis.',
		)];
	}

	/**
	 * A value that changes only for the template that starts or stops hosting the report.
	 */
	public function hostValue(string $relativePath): string
	{
		return $this->messageFor($relativePath) ?? 'none';
	}

	private function messageFor(string $relativePath): ?string
	{
		$problems = $this->harvester->harvest()->getSourceProblems();
		if ($problems === []) {
			return null;
		}

		$files = $this->universe->files();
		if ($files === [] || $this->universe->relativePath($files[0]) !== $relativePath) {
			return null;
		}

		return 'Latte customs harvest: ' . implode('; ', $problems) . '.';
	}

}
