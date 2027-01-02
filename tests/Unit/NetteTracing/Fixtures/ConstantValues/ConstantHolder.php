<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing\Fixtures\ConstantValues;

use ArrayObject;

final class ConstantHolder extends ArrayObject
{

	public const NAME = self::PREFIX . 'me';

	public const PREFIX = 'na';

	public const LIST = [self::NAME => Kind::TEXT, 'inherited' => parent::ARRAY_AS_PROPS];

	public const KIND = Kind::A;

	public const NESTED = ['kinds' => [Kind::A]];

	public const INDIRECT = [Kind::DEFAULT];

	public const MISSING = Missing::NAME;

	public const MISSING_CONSTANT = self::NOWHERE;

}
