<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\PropertyDefaults;

enum Kind: string
{

	case Small = 'small';

	public const DEFAULT = self::Small;

	public const TEXT = 'text';

}
