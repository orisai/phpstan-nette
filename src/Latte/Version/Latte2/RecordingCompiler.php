<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte2;

use Latte\Compiler;
use Latte\MacroNode;
use Latte\Macros\CoreMacros;
use function get_class;

final class RecordingCompiler extends Compiler
{

	/** @var list<array{string, int}> */
	private array $expanded = [];

	/** @var list<int> */
	private array $sandboxLines = [];

	public function expandMacro(string $name, string $args, string $modifiers = '', ?string $nPrefix = null): MacroNode
	{
		$this->expanded[] = [$name, $this->getLine() ?? 1];

		$node = parent::expandMacro($name, $args, $modifiers, $nPrefix); // @phpstan-ignore method.internal
		if ($name === 'sandbox' && get_class($node->macro) === CoreMacros::class) {
			$this->sandboxLines[] = $node->startLine;
		}

		return $node;
	}

	/**
	 * @return list<array{string, int}>
	 */
	public function getExpanded(): array
	{
		return $this->expanded;
	}

	/**
	 * @return list<int> the lines of the {sandbox} tags Latte itself compiles
	 */
	public function getSandboxLines(): array
	{
		return $this->sandboxLines;
	}

}
