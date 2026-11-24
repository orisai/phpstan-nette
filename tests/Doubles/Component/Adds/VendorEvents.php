<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Adds;

use Nette\SmartObject;

/**
 * @method void onDone(mixed $value)
 */
final class VendorEvents
{

	use SmartObject;

	/** @var list<callable(mixed): void> */
	public array $onDone = [];

}
