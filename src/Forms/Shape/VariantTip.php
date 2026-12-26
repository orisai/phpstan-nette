<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shape;

use function array_diff;
use function array_values;
use function count;
use function implode;
use function sprintf;

/** Which of the containers that can be under one name have a child. */
final class VariantTip
{

	private function __construct()
	{
	}

	/**
	 * @param string|null $container the name the containers are under, null where the read does not tell it
	 * @return string|null null where the methods creating the containers are not known
	 */
	public static function of(ShapeOrigin $origin, ?string $container, string $name): ?string
	{
		$holders = $origin->holdersOf($name);
		$lackers = array_values(array_diff($origin->lackersOf($name), $holders));
		if ($holders === []) {
			return null;
		}

		$written = $container === null ? 'container' : "'$container'";

		if ($lackers === []) {
			return sprintf(
				"%s %s it to %s on some paths only.",
				implode(', ', $holders),
				count($holders) === 1 ? 'adds' : 'add',
				$container === null ? 'the container' : $written,
			);
		}

		return sprintf(
			"The %s of %s has it, the %s of %s does not.",
			$written,
			implode(', ', $holders),
			$written,
			implode(', ', $lackers),
		);
	}

}
