<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Trace\Toolkit;

use PHPStan\Parser\Parser;
use function file_put_contents;
use function realpath;
use const FILE_APPEND;
use const LOCK_EX;

final class CountingParser implements Parser
{

	private Parser $inner;

	private string $flavour;

	private ?string $logFile;

	/** @var array<string, int> */
	private array $counts = [];

	public function __construct(Parser $inner, string $flavour = 'rich', ?string $logFile = null)
	{
		$this->inner = $inner;
		$this->flavour = $flavour;
		$this->logFile = $logFile;
	}

	public function parseFile(string $file): array
	{
		$real = realpath($file);
		$key = $real === false ? $file : $real;
		$this->counts[$key] = ($this->counts[$key] ?? 0) + 1;
		if ($this->logFile !== null) {
			file_put_contents($this->logFile, $this->flavour . "\t" . $key . "\n", FILE_APPEND | LOCK_EX);
		}

		return $this->inner->parseFile($file);
	}

	public function parseString(string $sourceCode): array
	{
		return $this->inner->parseString($sourceCode);
	}

	/**
	 * @return array<string, int>
	 */
	public function counts(): array
	{
		return $this->counts;
	}

}
