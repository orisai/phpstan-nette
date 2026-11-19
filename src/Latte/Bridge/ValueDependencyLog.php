<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use PHPStan\Analyser\ValueDependencyCollector;
use Throwable;
use function array_pop;
use function is_array;
use function is_string;
use function ksort;
use function sha1;
use const SORT_STRING;

// The values extensions declare through DependencyTracker while a body is typed by the scope, recorded into every
// envelope being computed: no read-set file reflects them, so the envelope re-asks each value's extension.
final class ValueDependencyLog
{

	/** @var list<array<string, array{string, string, string}>> */
	private array $frames = [];

	private ValueDependencyCollector $collector;

	public function __construct(ValueDependencyCollector $collector)
	{
		$this->collector = $collector;
	}

	public function begin(): void
	{
		$this->frames[] = [];
	}

	/**
	 * @return list<array{string, string, string}>
	 */
	public function end(): array
	{
		$values = array_pop($this->frames) ?? [];
		ksort($values, SORT_STRING);

		$list = [];
		foreach ($values as $value) {
			$list[] = $value;
		}

		return $list;
	}

	/**
	 * @param list<array{string, string, string}> $values
	 */
	public function record(array $values): void
	{
		foreach ($values as $value) {
			$id = sha1($value[0] . "\0" . $value[1]);
			foreach ($this->frames as $index => $_) {
				$this->frames[$index][$id] = $value;
			}
		}
	}

	/**
	 * @param mixed $values
	 */
	public function isCurrent($values): bool
	{
		if (!is_array($values)) {
			return false;
		}

		foreach ($values as $value) {
			if (
				!is_array($value)
				|| !is_string($value[0] ?? null)
				|| !is_string($value[1] ?? null)
				|| !is_string($value[2] ?? null)
			) {
				return false;
			}

			$extension = $this->collector->getExtension($value[0]);
			if ($extension === null) {
				return false;
			}

			try {
				if ($extension->getValue($value[1]) !== $value[2]) {
					return false;
				}
			} catch (Throwable $e) {
				return false;
			}
		}

		return true;
	}

}
