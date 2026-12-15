<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

final class CfOwnInput extends TextInput
{

}

final class CfFilledStaysDeclared
{

	public function own(CfOwnInput $input): void
	{
		if ($input->isFilled()) {
			dumpType($input->getValue()); // => mixed
		}
	}

}
