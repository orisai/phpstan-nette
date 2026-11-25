<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Adds\Packages\Unrelated;

final class UnrelatedStore
{

	/** @var list<object> */
	public array $values = [];

	public function store(object $value): void
	{
		$this->values[] = $value;
	}

}
