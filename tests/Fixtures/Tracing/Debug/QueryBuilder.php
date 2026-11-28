<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\Tracing\Debug;

use function implode;

final class QueryBuilder
{

	/** @var list<string> */
	private array $parts = [];

	public function select(string $columns): self
	{
		$this->parts[] = 'SELECT ' . $columns;

		return $this;
	}

	public function where(string $condition): self
	{
		$this->parts[] = 'WHERE ' . $condition;

		return $this;
	}

	public function orderBy(string $column): self
	{
		$this->parts[] = 'ORDER BY ' . $column;

		return $this;
	}

	public function getSql(): string
	{
		return implode(' ', $this->parts);
	}

}
