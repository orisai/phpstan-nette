<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

final class LateBindingControl extends LateBindingBaseControl
{

	protected static function label(): string
	{
		return 'late';
	}

}
