<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use function basename;
use function count;
use function is_array;
use function is_int;
use function pathinfo;
use function serialize;
use function strpos;
use const PATHINFO_EXTENSION;

/**
 * The files whose lines render facts may name, or be put in order by. Of any other file read for them, the facts tell
 * nothing that an edit moving its code could change.
 */
final class PositionedFiles
{

	/** Facts as text, null where a line in them is of a file they do not tell. */
	private ?string $facts;

	/**
	 * @param array<mixed> $facts PhpRenderFacts::toArray()
	 */
	public function __construct(array $facts)
	{
		unset($facts['readSet']);
		$this->facts = self::isAnyUnplaced($facts) ? null : serialize($facts);
	}

	public function mayHold(string $file): bool
	{
		// What is no PHP is not read as such.
		return $this->facts === null
			|| pathinfo($file, PATHINFO_EXTENSION) !== 'php'
			|| strpos($this->facts, basename($file)) !== false;
	}

	/**
	 * @param array<mixed> $facts
	 */
	private static function isAnyUnplaced(array $facts): bool
	{
		foreach ($facts as $key => $value) {
			if (is_int($value) && !isset($facts['file'])) {
				return true;
			}

			// Creations are in the order of the offsets they are identified by, compared as texts.
			if (is_array($value) && (($key === 'creations' && count($value) > 1) || self::isAnyUnplaced($value))) {
				return true;
			}
		}

		return false;
	}

}
