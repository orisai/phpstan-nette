<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte2;

use Latte\Compiler;
use Latte\MacroNode;

// The compiler recording every macro it expands, by name, with the line.
final class RecordingCompiler extends Compiler
{

	/** @var list<array{string, int}> */
	private array $expanded = [];

	public function expandMacro(string $name, string $args, string $modifiers = '', ?string $nPrefix = null): MacroNode
	{
		$this->expanded[] = [$name, $this->getLine() ?? 1];

		return parent::expandMacro($name, $args, $modifiers, $nPrefix); // @phpstan-ignore method.internal
	}

	/**
	 * @return list<array{string, int}>
	 */
	public function getExpanded(): array
	{
		return $this->expanded;
	}

}
