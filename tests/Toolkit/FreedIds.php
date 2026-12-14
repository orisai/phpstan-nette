<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use function spl_object_id;

/**
 * Creates objects until one takes a freed object's id or every freed id is taken again, counting, never timing; the
 * creator closure must exist before the object is freed, or it takes the id.
 */
final class FreedIds
{

	/**
	 * @template T of object
	 * @param callable(): T $create allocating the one object it returns
	 * @return T|null
	 */
	public static function takenBy(int $id, callable $create): ?object
	{
		$created = [];
		$top = 0;
		$fresh = 0;
		while ($fresh < 1_000) {
			$object = $create();
			// @phpstan-ignore assign.unused (kept, so no object created frees its id)
			$created[] = $object;
			$objectId = spl_object_id($object);
			if ($objectId === $id) {
				return $object;
			}

			$fresh = $objectId === $top + 1 ? $fresh + 1 : 0;
			$top = $objectId > $top ? $objectId : $top;
		}

		return null;
	}

}
