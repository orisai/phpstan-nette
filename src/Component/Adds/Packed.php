<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use JsonException;
use function base64_decode;
use function base64_encode;
use function json_decode;
use function json_encode;
use function serialize;
use function substr;
use function unserialize;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

// What a worker sends to the end of the run as one string, JSON where its strings are valid UTF-8 (a third of what
// PHPStan's serialisation of the arrays takes), serialised and base64-encoded otherwise: PHPStan's transport of the
// collected data from a worker does not survive a string that is not valid UTF-8.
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
			return 'b' . base64_encode(serialize($data));
		}
	}

	/**
	 * @return array<mixed>
	 */
	public static function unpack(string $packed): array
	{
		/** @var array<mixed> $data */
		$data = $packed[0] === 'b'
			? unserialize((string) base64_decode(substr($packed, 1), true))
			: json_decode($packed, true, 512, JSON_THROW_ON_ERROR);

		return $data;
	}

}
