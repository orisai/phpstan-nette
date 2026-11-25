<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Dispatch;

use PhpParser\Node;
use PHPStan\Reflection\ClassReflection;

// Answers read from declarations alone, kept for the traces of one consumer in a process, each with the files whose
// declarations it read: a trace taking an answer depends on them as the trace computing it did.
final class DeclarationMemo
{

	/** @var array<string, array{Node|null, ClassReflection|string|null, list<string>}> */
	private array $entries = [];

	/**
	 * @return array{ClassReflection|string|null, list<string>}|null
	 */
	public function get(string $key, ?Node $node): ?array
	{
		$entry = $this->entries[$key] ?? null;

		return $entry !== null && $entry[0] === $node ? [$entry[1], $entry[2]] : null;
	}

	/**
	 * @param ClassReflection|string|null $value
	 * @param list<string> $files
	 */
	public function set(string $key, ?Node $node, $value, array $files): void
	{
		$this->entries[$key] = [$node, $value, $files];
	}

}
