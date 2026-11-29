<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use PHPStan\Parser\Parser;

final class CountingParser implements Parser
{

	public int $count = 0;

	private Parser $parser;

	public function __construct(Parser $parser)
	{
		$this->parser = $parser;
	}

	public function parseFile(string $file): array
	{
		$this->count++;

		return $this->parser->parseFile($file);
	}

	public function parseString(string $sourceCode): array
	{
		$this->count++;

		return $this->parser->parseString($sourceCode);
	}

}
