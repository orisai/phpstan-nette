<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte3;

use Latte\Compiler\Nodes\TemplateNode;
use Latte\Engine;
use OriPhpstan\Nette\Latte\Compile\Diagnostic;

/**
 * The outcome of one Latte3Compiler::parse(): the engine, the pre-pass tree generate() mutates in place, the
 * captured declarations and the tag records of the parse, or the failure.
 */
final class ParsedTemplate
{

	private ?Engine $engine;

	private ?TemplateNode $node;

	/** @var list<CapturedDeclaration> */
	private array $declarations;

	private ?TagRecorder $recorder;

	/** @var list<Diagnostic> */
	private array $diagnostics;

	/** @var array<string, list<int>> */
	private array $functionCallLines;

	private ?Diagnostic $failure;

	/**
	 * @param list<CapturedDeclaration> $declarations
	 * @param list<Diagnostic> $diagnostics
	 * @param array<string, list<int>> $functionCallLines
	 */
	private function __construct(
		?Engine $engine,
		?TemplateNode $node,
		array $declarations,
		?TagRecorder $recorder,
		array $diagnostics,
		array $functionCallLines,
		?Diagnostic $failure
	)
	{
		$this->engine = $engine;
		$this->node = $node;
		$this->declarations = $declarations;
		$this->recorder = $recorder;
		$this->diagnostics = $diagnostics;
		$this->functionCallLines = $functionCallLines;
		$this->failure = $failure;
	}

	/**
	 * @param list<CapturedDeclaration> $declarations
	 * @param list<Diagnostic> $diagnostics
	 * @param array<string, list<int>> $functionCallLines name as written => lines, in traversal order
	 */
	public static function parsed(
		Engine $engine,
		TemplateNode $node,
		array $declarations,
		TagRecorder $recorder,
		array $diagnostics,
		array $functionCallLines
	): self
	{
		return new self($engine, $node, $declarations, $recorder, $diagnostics, $functionCallLines, null);
	}

	public static function failed(Diagnostic $failure): self
	{
		return new self(null, null, [], null, [], [], $failure);
	}

	public function getEngine(): ?Engine
	{
		return $this->engine;
	}

	public function getNode(): ?TemplateNode
	{
		return $this->node;
	}

	/**
	 * @return list<CapturedDeclaration>
	 */
	public function getDeclarations(): array
	{
		return $this->declarations;
	}

	public function getRecorder(): ?TagRecorder
	{
		return $this->recorder;
	}

	/**
	 * @return list<Diagnostic>
	 */
	public function getDiagnostics(): array
	{
		return $this->diagnostics;
	}

	/**
	 * @return array<string, list<int>>
	 */
	public function getFunctionCallLines(): array
	{
		return $this->functionCallLines;
	}

	public function getFailure(): ?Diagnostic
	{
		return $this->failure;
	}

}
