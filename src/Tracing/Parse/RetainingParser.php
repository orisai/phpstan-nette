<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Parse;

use PhpParser\Node\Stmt;
use PHPStan\Parser\Parser;

// The shared parses of a consumer keeping what it parsed for the process, as the method summaries do: the shared
// parser keeps them too, so every other consumer is served the same nodes.
final class RetainingParser implements Parser
{

	private SharedRichParser $parser;

	public function __construct(SharedRichParser $parser)
	{
		$this->parser = $parser;
	}

	/**
	 * @return array<Stmt>
	 */
	public function parseFile(string $file): array
	{
		return $this->parser->retain($file);
	}

	/**
	 * @return array<Stmt>
	 */
	public function parseString(string $sourceCode): array
	{
		return $this->parser->parseString($sourceCode);
	}

}
