<?php declare(strict_types = 1);

namespace Fixture;

final class Sample
{

	public function covered(int $value): int
	{
		if ($value > 0) {
			return $value;
		}

		$value = -$value;
		$value *= 2;

		return $value;
	}

	public function uncovered(): string
	{
		$text = 'a';
		$text .= 'b';

		return $text;
	}

}

function helper(): int
{
	return 1;
}
