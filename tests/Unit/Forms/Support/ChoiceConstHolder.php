<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Support;

final class ChoiceConstHolder
{

	public const STRING_KEYS = ['draft' => 'Draft', 'live' => 'Live'];

	public const INT_KEYS = [1 => 'Low', 2 => 'High'];

	public const STRING_VALUES = ['x', 'y', 'z'];

	public const GROUPS = ['g' => ['a' => 'A', 5 => 'Five'], 'b' => 'B'];

	public const NOT_AN_ARRAY = 'scalar';

	public const FLOAT_VALUES = [1.5];

	public const SHARED = 'shared';

	public const SHARED_TWICE = [self::SHARED => 'a', self::SHARED . '2' => 'b'];

	public const VIA_MISSING_CLASS = [MissingConstHolder::KEY => 'a'];

}
