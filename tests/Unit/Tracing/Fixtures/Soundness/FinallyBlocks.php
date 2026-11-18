<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

use Exception;

final class FinallyBlocks
{

	public bool $flag = false;

	public function onReturn(): void
	{
		try {
			if ($this->flag) {
				return;
			}

			mark('tryEnd');
		} finally {
			mark('finally');
		}
	}

	public function onThrow(): void
	{
		try {
			throw new Exception();
		} finally {
			mark('finally');
		}
	}

	public function onBreakAndContinue(): void
	{
		foreach ([1, 2] as $item) {
			try {
				if ($this->flag) {
					break;
				}

				continue;
			} finally {
				mark('finally');
			}
		}

		mark('afterLoop');
	}

	public function returnReplacesAThrow(): void
	{
		try {
			throw new Exception();
		} finally {
			mark('finally');

			return;
		}
	}

	public function throwReplacesAReturn(): void
	{
		try {
			return;
		} finally {
			throw new Exception();
		}
	}

	public function notOnExit(): void
	{
		try {
			exit();
		} finally {
			mark('finally');
		}
	}

	public function afterACatch(): void
	{
		try {
			throw new Exception();
		} catch (Exception $e) {
			mark('caught');

			return;
		} finally {
			mark('finally');
		}
	}

}
