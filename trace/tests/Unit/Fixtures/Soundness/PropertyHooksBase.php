<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Trace\Unit\Fixtures\Soundness;

class PropertyHooksBase
{

	public mixed $inherited = null {
		get {
			mark('parentGet');

			return $this->inherited;
		}
	}

}
