<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use function spl_object_id;

// The objects a value may be, by abstract identity, so the set of them stays finite: the traced object itself, or an
// object a domain introduces (a template it creates), named by the domain without the core's prefix.
final class ValueId
{

	public const ENTRY = '@this';

	public const THIS = "\0this";

	public const RETURNED = "\0return";

	public static function result(object $call): string
	{
		return "\0call:" . spl_object_id($call);
	}

}
