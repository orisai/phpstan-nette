<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

final class HookedHolder
{

	public function __construct(
		private Traced $kept,
	)
	{
	}

	public Traced $traced {
		get {
			mark('holderGet', $this->kept);

			return $this->kept;
		}
	}

}
