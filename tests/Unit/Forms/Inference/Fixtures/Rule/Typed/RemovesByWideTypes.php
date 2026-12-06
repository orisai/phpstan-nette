<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use ArrayAccess;
use Nette\ComponentModel\IContainer;

final class RemovesByWideTypes
{

	public function anyObject(object $object): void
	{
		unset($object['form']);
	}

	/**
	 * @param ArrayAccess<string, mixed> $access
	 */
	public function access(ArrayAccess $access): void
	{
		unset($access['form']);
	}

	/**
	 * @param array<string, mixed>|IContainer $either
	 */
	public function either($either): void
	{
		unset($either['form']);
	}

	/**
	 * @param iterable<string, mixed> $values
	 */
	public function iterable(iterable $values): void
	{
		unset($values['form']);
	}

}
