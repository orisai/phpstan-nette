<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

/**
 * What a method tag declares, with parameters by position, so values written on methods naming them differently compare.
 */
interface TagValue
{

	public function equals(self $other): bool;

	/**
	 * @return string the operands as written, e.g. `$name App\PhoneInput`
	 */
	public function describe(): string;

}
