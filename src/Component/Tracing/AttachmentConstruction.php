<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

// The construction of an object by `new` (AttachmentTracer::construction()): the classes of the forms containers its
// clone copies once constructed, on every path, and of the children between; the statements and calls the
// construction reached, by file; whether the object escaped in it; the files the trace read.
final class AttachmentConstruction
{

	/** @var array{non-empty-list<string>, list<string>}|null */
	private ?array $forms;

	/** @var array<string, list<array{int, int}>> */
	private array $reached;

	private bool $escaped;

	/** @var list<string> */
	private array $readFiles;

	/** @var list<array{string, string}> */
	private array $valueDependencies;

	/**
	 * @param array{non-empty-list<string>, list<string>}|null $forms
	 * @param array<string, list<array{int, int}>> $reached
	 * @param list<string> $readFiles
	 * @param list<array{string, string}> $valueDependencies
	 */
	public function __construct(
		?array $forms,
		array $reached,
		bool $escaped,
		array $readFiles,
		array $valueDependencies = []
	)
	{
		$this->valueDependencies = $valueDependencies;
		$this->forms = $forms;
		$this->reached = $reached;
		$this->escaped = $escaped;
		$this->readFiles = $readFiles;
	}

	/**
	 * @return array{non-empty-list<string>, list<string>}|null
	 */
	public function getForms(): ?array
	{
		return $this->forms;
	}

	public function reaches(string $file, int $position): bool
	{
		foreach ($this->reached[$file] ?? [] as [$start, $end]) {
			if ($start <= $position && $position <= $end) {
				return true;
			}
		}

		return false;
	}

	// The class hierarchy values the construction's answers of a closed project rest on.

	/**
	 * @return list<array{string, string}>
	 */
	public function getValueDependencies(): array
	{
		return $this->valueDependencies;
	}

	public function hasEscaped(): bool
	{
		return $this->escaped;
	}

	/**
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		return $this->readFiles;
	}

}
