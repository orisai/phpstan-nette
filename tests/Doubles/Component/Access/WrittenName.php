<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access;

final class WrittenName
{

	public const ONE = 'one';

	public const LIST = ['one', 'two'];

	public const MAP = ['one' => 1, 'two' => 2];

	public const NESTED = [['one']];

	public const MANY = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i'];

	public const NONE = [];

}
