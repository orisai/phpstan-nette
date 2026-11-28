<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shapes;

use OriPhpstan\Nette\Forms\Shape\FormShape;

final class ShapeAnswer
{

	private ?FormShape $shape;

	/** @var list<string> */
	private array $readFiles;

	/** @var array<string, string> */
	private array $dependencies;

	private bool $provisional;

	/**
	 * @param list<string> $readFiles
	 * @param array<string, string> $dependencies
	 */
	public function __construct(?FormShape $shape, array $readFiles, array $dependencies, bool $provisional = false)
	{
		$this->shape = $shape;
		$this->readFiles = $readFiles;
		$this->dependencies = $dependencies;
		$this->provisional = $provisional;
	}

	public function asProvisional(): self
	{
		return new self($this->shape, $this->readFiles, $this->dependencies, true);
	}

	// An answer to a question asked again while it was open (no answer), or computed while a question it asked was
	// open: it depends on what asked first, so it is kept only until the outermost question is answered.
	public function isProvisional(): bool
	{
		return $this->provisional;
	}

	// Null where the trace knows no form there.
	public function getShape(): ?FormShape
	{
		return $this->shape;
	}

	// The first-party files the answer was read from: an edit of one may change it.

	/**
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		return $this->readFiles;
	}

	// What a reader of the answer depends on, as DependencyRecorder records it: the first-party files read, those the
	// value resolution read and the classes found absent.

	/**
	 * @return array<string, string>
	 */
	public function getDependencies(): array
	{
		return $this->dependencies;
	}

}
