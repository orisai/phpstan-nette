<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing\Fixtures\ConstantValues;

enum Kind: string
{

	public const DEFAULT = self::A;

	public const TEXT = 'text';

	case A = 'a';

}
