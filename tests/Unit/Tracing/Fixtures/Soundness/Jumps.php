<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

final class Jumps
{

	public bool $flag = false;

	public function skipping(): void
	{
		$this->forward(new Traced());
		mark('afterForward');
	}

	public function looping(): void
	{
		$this->backward(new Traced());
	}

	public function inAClosure(): void
	{
		$traced = new Traced();
		$jump = function () use ($traced): void {
			goto end;
			mark('skipped', $traced);
			end:
		};
		$jump();
	}

	/**
	 * @param mixed $value
	 */
	private function forward($value): void
	{
		goto end;
		mark('skipped', $value);
		end:
		mark('reached');
	}

	/**
	 * @param mixed $value
	 */
	private function backward($value): void
	{
		start:
		mark('looped', $value);
		if ($this->flag) {
			goto start;
		}
	}

}
