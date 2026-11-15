<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Compile;

final class CompileResult
{

	private ?string $phpSource;

	private string $className;

	/** @var array<Diagnostic> */
	private array $diagnostics;

	/** @var array<string, list<int>> */
	private array $tagUses;

	/**
	 * @param array<Diagnostic> $diagnostics
	 * @param array<string, list<int>> $tagUses
	 */
	private function __construct(?string $phpSource, string $className, array $diagnostics, array $tagUses = [])
	{
		$this->tagUses = $tagUses;
		$this->phpSource = $phpSource;
		$this->className = $className;
		$this->diagnostics = $diagnostics;
	}

	/**
	 * @param array<Diagnostic> $diagnostics
	 * @param array<string, list<int>> $tagUses
	 */
	public static function success(string $phpSource, string $className, array $diagnostics, array $tagUses = []): self
	{
		return new self($phpSource, $className, $diagnostics, $tagUses);
	}

	public static function failure(string $className, Diagnostic $parseError): self
	{
		return new self(null, $className, [$parseError]);
	}

	public function getPhpSource(): ?string
	{
		return $this->phpSource;
	}

	public function getClassName(): string
	{
		return $this->className;
	}

	/**
	 * @return array<Diagnostic>
	 */
	public function getDiagnostics(): array
	{
		return $this->diagnostics;
	}

	// The tags the template uses that the configured engine adds to the core ones, by bare name (an n:attribute
	// without its prefix), with the lines using them.

	/**
	 * @return array<string, list<int>>
	 */
	public function getTagUses(): array
	{
		return $this->tagUses;
	}

}
