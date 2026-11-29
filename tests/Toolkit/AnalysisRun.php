<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use function implode;
use function preg_match;

// One spawned `phpstan analyse` run, reduced to the two things a cold-vs-warm invalidation scenario
// ever asks: the full `file:line :: identifier :: message` error SET (never an exit code, never a
// count) and the result cache's own verbosity line, which is what turns "did the fix stay granular"
// into an assertable number instead of a hope.
final class AnalysisRun
{

	// PHPStan names the time a restore took only past 5 s (ResultCacheManager), with a decimal point.
	private const RESTORED_PATTERN = '~Result cache restored(?: in [\d.]+ seconds)?\. (\d+) files? will be reanalysed\.~';

	/** @var list<string> */
	private array $errors;

	private string $diagnostics;

	/** @var list<string> */
	private array $analysedFiles;

	/**
	 * @param list<string> $errors
	 * @param list<string> $analysedFiles
	 */
	public function __construct(array $errors, string $diagnostics, array $analysedFiles = [])
	{
		$this->errors = $errors;
		$this->diagnostics = $diagnostics;
		$this->analysedFiles = $analysedFiles;
	}

	// The files this run analysed, relative to the scenario's source directory, sorted: on a warm run
	// exactly the ones the result cache re-queued.

	/**
	 * @return list<string>
	 */
	public function getAnalysedFiles(): array
	{
		return $this->analysedFiles;
	}

	public function getErrorText(): string
	{
		return $this->errors === [] ? '(no errors)' : implode("\n", $this->errors);
	}

	public function getDiagnostics(): string
	{
		return $this->diagnostics;
	}

	// null means the run never restored a cache at all - a cold run, or a warm run whose whole cache
	// was thrown away (a changed `metadata do not match` salt is exactly that). Distinguishing the
	// two from "restored, 0 reanalysed" is the whole point: a coarse invalidation mechanism shows up
	// here as null or as a corpus-sized count, never as a wrong error set.
	public function getReanalysedFiles(): ?int
	{
		if (preg_match(self::RESTORED_PATTERN, $this->diagnostics, $matches) !== 1) {
			return null;
		}

		return (int) $matches[1];
	}

	// The diagnostic line of a restore re-queueing that many files, as a pattern.
	public static function restoredPattern(int $files): string
	{
		return '~Result cache restored(?: in [\d.]+ seconds)?\. ' . $files . ' files? will be reanalysed\.~';
	}

	public function isCacheRestored(): bool
	{
		return $this->getReanalysedFiles() !== null;
	}

	public function isSettled(): bool
	{
		return $this->getReanalysedFiles() === 0;
	}

}
