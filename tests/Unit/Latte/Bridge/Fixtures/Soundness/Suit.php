<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

enum Suit: string
{

	case Hearts = 'h';

	public const Label = 'suit';

}
