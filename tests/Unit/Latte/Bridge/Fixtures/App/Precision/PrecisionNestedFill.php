<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

trait PrecisionNestedFill
{

	use PrecisionDeepFill {
		deep as protected nestedDeep;
	}

}
