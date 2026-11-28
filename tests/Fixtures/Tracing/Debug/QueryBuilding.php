<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\Tracing\Debug;

use function OriPhpstan\Nette\Tracing\Testing\dumpTrace;

final class QueryBuilding
{

	private QueryBuilder $stored;

	/**
	 * @param list<string> $columns
	 */
	public function build(bool $onlyActive, array $columns): string
	{
		$qb = new QueryBuilder();
		$qb->select('a');
		if ($onlyActive) {
			$qb->where('x');
		}

		foreach ($columns as $column) {
			$qb->orderBy($column);
		}

		dumpTrace($qb);

		return $qb->getSql();
	}

	public function arrived(QueryBuilder $qb, bool $flag): void
	{
		$this->filter($qb, $flag);
		unknownFunction($qb);
		dumpTrace($qb);
	}

	public function fromProperty(): void
	{
		$qb = $this->stored;
		$qb->where('stored');
		dumpTrace($qb);
	}

	/**
	 * @param mixed $factory
	 */
	public function either(bool $fresh, $factory): void
	{
		if ($fresh) {
			$qb = new QueryBuilder();
		} else {
			$qb = $factory->create();
			assert($qb instanceof QueryBuilder);
		}

		$qb->select('b');
		dumpTrace($qb);
	}

	private function filter(QueryBuilder $qb, bool $flag): void
	{
		if ($flag) {
			$qb->where('flagged');
		} else {
			$qb->orderBy('b');
		}
	}

}
