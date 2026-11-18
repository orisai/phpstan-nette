<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

final class Conditions
{

	public bool $flag = false;

	public int $number = 0;

	public function elseifCondition(): void
	{
		if ($this->first()) {
			mark('a');
		} elseif ($this->second()) {
			mark('b');
		}
	}

	public function elseifAfterATrueCondition(): void
	{
		if (true) {
			mark('a');
		} elseif ($this->second()) {
			mark('b');
		}
	}

	public function matchArmCondition(): void
	{
		$value = match (true) {
			$this->flag => 1,
			$this->second(), $this->third() => 2,
			default => 3,
		};
		mark('afterMatch');
	}

	public function matchWithoutDefault(): void
	{
		$value = match ($this->number) {
			1 => $this->one(),
			2 => throw new \LogicException(),
		};
		mark('afterMatch');
	}

	public function switchCaseCondition(int $value): void
	{
		switch ($value) {
			case 1:
				mark('one');

				break;
			case $this->second():
				mark('two');

				break;
		}
	}

	private function first(): int
	{
		mark('first');

		return 1;
	}

	private function second(): int
	{
		mark('second');

		return 1;
	}

	private function third(): int
	{
		mark('third');

		return 1;
	}

	private function one(): int
	{
		mark('one');

		return 1;
	}

}
