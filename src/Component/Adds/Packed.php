<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use JsonException;
use function json_decode;
use function json_encode;
use function serialize;
use function unserialize;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

// What a worker sends to the end of the run as one string, JSON where its strings are valid UTF-8 (a third of what
// PHPStan's serialisation of the arrays takes), serialised otherwise.
final class Packed
{

	/**
	 * @param array<mixed> $data
	 */
	public static function pack(array $data): string
	{
		try {
			return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			return serialize($data);
		}
	}

	/**
	 * @return array<mixed>
	 */
	public static function unpack(string $packed): array
	{
		/** @var array<mixed> $data */
		$data = $packed[0] === 'a' ? unserialize($packed) : json_decode($packed, true, 512, JSON_THROW_ON_ERROR);

		return $data;
	}

}
