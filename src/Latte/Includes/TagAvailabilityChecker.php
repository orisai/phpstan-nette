<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use function preg_match;
use function reset;
use function sprintf;
use function ucfirst;

// Tags on the same tracing as filters: a tag the configured engine lacks is known when every way rendering the
// template registers it on its engine before the render, possibly unknown when only some do (or one registers tags
// it cannot read), and unknown when none does or one does only afterwards. A way through a Latte\Engine of its own
// has only the tags it installs, so a tag of the configured engine is possibly unknown there, and unknown when every
// way is such an engine without it.
final class TagAvailabilityChecker
{

	public const POSSIBLY_IDENTIFIER = 'orisai.nette.latte.possiblyUnknownMacro';

	private const IDENTIFIER = 'orisai.nette.latte.unknownMacro';

	private const UNKNOWN_PATTERN = "~^Unknown Latte macro or attribute '([^']+)'\\.$~";

	private RenderTimeCustoms $renderTimeCustoms;

	public function __construct(RenderTimeCustoms $renderTimeCustoms)
	{
		$this->renderTimeCustoms = $renderTimeCustoms;
	}

	/**
	 * @param array<Diagnostic> $diagnostics
	 * @param array<string, list<int>> $tagUses
	 * @return list<Diagnostic>
	 */
	public function adjust(string $projectRelativePath, array $diagnostics, array $tagUses): array
	{
		$adjusted = [];
		foreach ($diagnostics as $diagnostic) {
			if (
				$diagnostic->getIdentifier() !== self::IDENTIFIER
				|| preg_match(self::UNKNOWN_PATTERN, $diagnostic->getMessage(), $m) !== 1
			) {
				$adjusted[] = $diagnostic;

				continue;
			}

			$name = $m[1];
			$availability = $this->renderTimeCustoms->availability('tag', $projectRelativePath, $name, false);
			if ($availability === null) {
				continue;
			}

			$adjusted[] = $this->diagnostic($projectRelativePath, $name, $availability, $diagnostic->getLatteLine())
				?? $diagnostic;
		}

		foreach ($tagUses as $name => $lines) {
			$availability = $this->renderTimeCustoms->availability('tag', $projectRelativePath, $name, true);
			$line = reset($lines);
			if ($availability === null || $line === false) {
				continue;
			}

			$adjusted[] = $this->diagnostic($projectRelativePath, $name, $availability, $line)
				?? new Diagnostic(self::IDENTIFIER, sprintf("Unknown Latte macro or attribute '%s'.", $name), $line);
		}

		return $adjusted;
	}

	/**
	 * @param array{certain: bool, reason: string|null} $availability
	 */
	private function diagnostic(string $projectRelativePath, string $name, array $availability, int $line): ?Diagnostic
	{
		if (!$availability['certain']) {
			return new Diagnostic(
				self::POSSIBLY_IDENTIFIER,
				sprintf("Latte macro or attribute '%s' might not exist.", $name),
				$line,
				ucfirst($availability['reason'] ?? 'not every way rendering this template registers it') . '.',
			);
		}

		$late = $this->renderTimeCustoms->lateFor('tag', $projectRelativePath)[$name] ?? null;
		if ($late !== null) {
			return new Diagnostic(
				self::IDENTIFIER,
				sprintf("Unknown Latte macro or attribute '%s'.", $name),
				$line,
				$late . ' registers it only after rendering the template.',
			);
		}

		return $availability['reason'] === null
			? null
			: new Diagnostic(
				self::IDENTIFIER,
				sprintf("Unknown Latte macro or attribute '%s'.", $name),
				$line,
				ucfirst($availability['reason']) . '.',
			);
	}

}
