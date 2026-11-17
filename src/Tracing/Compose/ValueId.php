<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use function explode;
use function spl_object_id;
use function strlen;
use function strncmp;
use function substr;

// The objects a value may be, by abstract identity, so the set of them stays finite: the traced object itself, an
// object created where a traced value is handed to its constructor (one per `new`, whatever path or call reaches it),
// or an object a domain introduces (a template it creates), named by the domain without the core's prefix.
final class ValueId
{

	public const ENTRY = '@this';

	private const ALLOCATION_PREFIX = '@new:';

	public const THIS = "\0this";

	public const RETURNED = "\0return";

	public static function allocation(string $class, string $file, int $position): string
	{
		return self::ALLOCATION_PREFIX . $class . '@' . $file . ':' . $position;
	}

	// The class an allocation creates.
	public static function allocatedClass(string $id): string
	{
		return explode('@', substr($id, strlen(self::ALLOCATION_PREFIX)), 2)[0];
	}

	public static function isAllocation(string $id): bool
	{
		return strncmp($id, self::ALLOCATION_PREFIX, strlen(self::ALLOCATION_PREFIX)) === 0;
	}

	// An object of the core rather than a domain's.
	public static function isCore(string $id): bool
	{
		return strncmp($id, '@', 1) === 0;
	}

	public static function result(object $call): string
	{
		return "\0call:" . spl_object_id($call);
	}

}
