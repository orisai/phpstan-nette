<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\PropertyDefaults;

use DateTimeInterface;
use const PHP_INT_MAX;

class Defaults extends DefaultsBase
{

	private const ITEMS = ['a' => 1, 'b' => [self::NAME, null]];

	private const NAME = 'name';

	/** @var mixed */
	public $untyped;

	/** @var mixed */
	public $untypedNull = null;

	public int $typed;

	public ?int $nullable;

	public ?int $nullableNull = null;

	public static int $shared = 5;

	public static int $sharedTyped;

	public int $computed = 2 * (3 + 4) - 1;

	public string $joined = 'a' . self::NAME . 1;

	public string $parentConstant = parent::INHERITED;

	public string $otherConstant = DateTimeInterface::ATOM;

	public string $class = DefaultsBase::class;

	public string $ownClass = self::class;

	public string $magic = __CLASS__;

	public int $global = PHP_INT_MAX;

	/** @var array<mixed> */
	public array $items = self::ITEMS;

	public string $item = self::ITEMS['b'][0];

	public bool $chosen = self::NAME === 'name' ? true : false;

	public float $float = 1.5;

	/** @var string|null */
	public $coalesced = null ?? self::NAME;

	public string $heredoc = <<<TEXT
	first
	  second
	TEXT;

	public string $nowdoc = <<<'TEXT'
	$first
	TEXT;

}
