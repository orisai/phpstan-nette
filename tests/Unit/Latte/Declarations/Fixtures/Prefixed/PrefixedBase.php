<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\Prefixed;

use ArrayObject;
use Countable;
use stdClass;

/**
 * @phpstan-template C of ArrayObject
 * @template C of Countable
 */
abstract class PrefixedBase
{

	/** @phpstan-var list<int> */
	public array $prefixed = [];

	/**
	 * @phpstan-var list<int>
	 * @psalm-var list<string>
	 * @var array<mixed>
	 */
	public array $overridden = [];

	/**
	 * @phan-var list<bool>
	 * @var array<mixed>
	 */
	public array $phan = [];

	/** @var C */
	public $bound;

	/** @phpstan-var C|stdClass */
	public $either;

}
