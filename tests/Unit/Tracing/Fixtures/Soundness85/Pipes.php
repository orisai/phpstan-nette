<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness85;

use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\Traced;

final class Pipes
{

	public function pipedMethod(): void
	{
		$result = new Traced() |> $this->give(...);
		mark('piped', $result);
	}

	public function pipedClosure(): void
	{
		new Traced() |> (function (Traced $value): void {
			mark('inClosure', $value);
		});
	}

	public function pipedStatic(): void
	{
		new Traced() |> self::record(...);
	}

	public function chained(): void
	{
		$result = new Traced() |> $this->give(...) |> $this->give(...);
		mark('chained', $result);
	}

	private function give(Traced $value): Traced
	{
		mark('given', $value);

		return $value;
	}

	private static function record(Traced $value): void
	{
		mark('recorded', $value);
	}

}
