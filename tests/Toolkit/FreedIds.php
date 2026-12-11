<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use function spl_object_id;

// PHP gives a freed object's id to an object created later, the most recently freed first: objects are created until one
// takes the id or every id freed is taken again (a run of new ids). Counts, never time. The creator, a closure, is made
// before the object is freed, or the closure takes its id.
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
