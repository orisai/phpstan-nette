<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Bound;

use stdClass;
use function extract;

final class BoundLocals
{

	public function includeBefore(): void
	{
		include __DIR__ . '/parts/unresolved.php';
		$value = new stdClass();
		self::read($value);
	}

	public function includeAfter(): void
	{
		$value = new stdClass();
		self::read($value);
		include __DIR__ . '/parts/unresolved.php';
	}

	public function resolvedIncludeNotWriting(): void
	{
		$value = new stdClass();
		include __DIR__ . '/parts/other.php'; // include-targets: parts/other.php
		self::read($value);
	}

	public function resolvedIncludeReadTwice(): void
	{
		$value = new stdClass();
		include __DIR__ . '/parts/other.php'; // include-targets: parts/other.php
		self::read($value);
		self::read($value);
	}

	public function resolvedIncludeWriting(): void
	{
		$value = new stdClass();
		include __DIR__ . '/parts/value.php'; // include-targets: parts/value.php
		self::read($value);
	}

	public function unresolvedIncludeBetween(): void
	{
		$value = new stdClass();
		include __DIR__ . '/parts/unresolved.php';
		self::read($value);
	}

	public function includeInALeavingBranch(bool $condition): void
	{
		$value = new stdClass();
		if ($condition) {
			include __DIR__ . '/parts/unresolved.php';

			return;
		}

		self::read($value);
	}

	/**
	 * @param list<int> $items
	 */
	public function includeInALoop(array $items): void
	{
		$value = new stdClass();
		foreach ($items as $item) {
			self::read($value);
			include __DIR__ . '/parts/unresolved.php';
		}
	}

	/**
	 * @param array<string, mixed> $vars
	 */
	public function extractBefore(array $vars): void
	{
		extract($vars);
		$value = new stdClass();
		self::read($value);
	}

	/**
	 * @param array<string, mixed> $vars
	 */
	public function extractAfter(array $vars): void
	{
		$value = new stdClass();
		self::read($value);
		extract($vars);
	}

	/**
	 * @param array<string, mixed> $vars
	 */
	public function extractBetween(array $vars): void
	{
		$value = new stdClass();
		extract($vars);
		self::read($value);
	}

	/**
	 * @param array<string, mixed> $vars
	 */
	public function extractInALeavingBranch(array $vars, bool $condition): void
	{
		$value = new stdClass();
		if ($condition) {
			extract($vars);

			return;
		}

		self::read($value);
	}

	/**
	 * @param list<array<string, mixed>> $items
	 */
	public function extractInALoop(array $items): void
	{
		$value = new stdClass();
		foreach ($items as $vars) {
			self::read($value);
			extract($vars);
		}
	}

	public function referenced(): void
	{
		$value = new stdClass();
		$alias = &$value;
		self::read($value);
	}

	public function referenceParameter(stdClass &$value): void
	{
		self::read($value);
	}

	private static function read(object $value): void
	{
	}

}
