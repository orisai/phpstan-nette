<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use OriPhpstan\Trace\Support\OpenQuestions;
use PHPStan\Analyser\ResultCache\ResultCacheMetaExtension;
use function file_put_contents;
use function json_encode;
use function ksort;
use const FILE_APPEND;
use const LOCK_EX;

// Logs what the main process computed before any file is analysed: registered after the library's meta extensions,
// it runs after the pre-analysis build.
// @phpstan-ignore class.implementsDeprecatedInterface (the pre-analysis seam the library uses)
final class MainProcessComputationsMeta implements ResultCacheMetaExtension
{

	private OpenQuestions $questions;

	private string $log;

	public function __construct(OpenQuestions $questions, string $log)
	{
		$this->questions = $questions;
		$this->log = $log;
	}

	public function getKey(): string
	{
		return 'tests.mainProcessComputations';
	}

	public function getHash(): string
	{
		$computations = $this->questions->computations();
		ksort($computations);
		file_put_contents($this->log, (string) json_encode((object) $computations) . "\n", FILE_APPEND | LOCK_EX);

		return '';
	}

}
