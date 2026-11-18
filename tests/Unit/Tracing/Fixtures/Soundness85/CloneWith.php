<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness85;

use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\Holder;
use Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness\Traced;

final class CloneWith
{

	public function intoAKeptObject(Holder $unknown): void
	{
		$holder = new Holder(new Traced());
		$clone = clone($holder, ['held' => new Traced()]);
		mark('cloneHolds', $clone->held);
	}

	public function intoAnObjectNotKept(): void
	{
		$traced = new Traced();
		$clone = clone($traced, ['value' => new Traced()]);
	}

}
