<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Support;

enum EnumRuleCaseWithoutValue: string
{

	case Red = 'red';
	case Blue;

}
