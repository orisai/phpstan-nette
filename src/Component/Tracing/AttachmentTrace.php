<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

// The parent accessor calls of one traced body, by position, and the files the trace read.
final class AttachmentTrace
{

	/** @var array<int, AttachmentVerdict> */
	private array $verdicts;

	/** @var list<string> */
	private array $readFiles;

	/**
	 * @param array<int, AttachmentVerdict> $verdicts
	 * @param list<string> $readFiles
	 */
	public function __construct(array $verdicts, array $readFiles)
	{
		$this->verdicts = $verdicts;
		$this->readFiles = $readFiles;
	}

	public function verdictAt(int $position): ?AttachmentVerdict
	{
		return $this->verdicts[$position] ?? null;
	}

	/**
	 * @return array<int, AttachmentVerdict>
	 */
	public function getVerdicts(): array
	{
		return $this->verdicts;
	}

	/**
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		return $this->readFiles;
	}

}
