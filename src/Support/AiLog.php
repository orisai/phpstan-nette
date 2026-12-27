<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use function array_fill_keys;
use function array_pop;
use function count;
use function explode;
use function fopen;
use function fwrite;
use function getenv;
use function getmypid;
use function getrusage;
use function json_encode;
use const JSON_INVALID_UTF8_SUBSTITUTE;
use const JSON_PARTIAL_OUTPUT_ON_ERROR;

/** Measurement of the prototype, on where PROTOTYPE_LOG names a directory. */
final class AiLog
{

	private static ?string $dir = null;

	/** @var resource|null */
	private static $out = null;

	private static int $pid = 0;

	/** @var list<array{string, float, float, int}> */
	private static array $stack = [];

	public static int $bodies = 0;

	public static int $inPass = 0;

	public static int $inForms = 0;

	/** @var array<string, true>|null */
	private static ?array $skipped = null;

	/** What the prototype leaves out: PROTOTYPE_SKIP lists outside, adds, handlers, pass. */
	public static function skips(string $what): bool
	{
		return isset((self::$skipped ??= array_fill_keys(explode(',', (string) getenv('PROTOTYPE_SKIP')), true))[$what]);
	}

	public static function enabled(): bool
	{
		return (self::$dir ??= (string) getenv('PROTOTYPE_LOG')) !== '';
	}

	/** @param array<string, mixed> $data */
	public static function log(string $kind, array $data): void
	{
		if (!self::enabled()) {
			return;
		}

		if (self::$pid !== getmypid()) {
			self::$pid = (int) getmypid();
			self::$out = fopen(self::$dir . '/' . self::$pid . '.log', 'a') ?: null;
		}

		if (self::$out !== null) {
			fwrite(self::$out, json_encode(['k' => $kind] + $data, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
		}
	}

	public static function begin(string $what): void
	{
		self::$stack[] = [$what, self::cpu(), 0.0, self::$bodies];
	}

	/** @return array{cpu: float, own: float, bodies: int, in: string} */
	public static function end(): array
	{
		[, $start, $nested, $bodies] = array_pop(self::$stack);
		$cpu = self::cpu() - $start;
		$at = count(self::$stack) - 1;
		if ($at >= 0) {
			self::$stack[$at][2] += $cpu;
		}

		return ['cpu' => $cpu, 'own' => $cpu - $nested, 'bodies' => self::$bodies - $bodies, 'in' => $at >= 0 ? self::$stack[$at][0] : ''];
	}

	private static function cpu(): float
	{
		$usage = getrusage();

		return $usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec'] + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1e6;
	}

}
