<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use function array_key_last;
use function array_pop;
use function strpos;

/**
 * Tracks whether the current position sits directly at a named `{block}`/`{define}` body's own top level.
 */
final class BlockBodyTracker
{

	private int $depth = 0;

	/** @var list<array{name: string, bodyDepth: int}> */
	private array $stack = [];

	/**
	 * Call for every closing macro tag, before any other handling of it.
	 */
	public function closing(bool $closesBody): void
	{
		if ($this->depth > 0 && $closesBody) {
			$this->depth--;
		}

		while ($this->stack !== [] && $this->stack[array_key_last($this->stack)]['bodyDepth'] > $this->depth) {
			array_pop($this->stack);
		}
	}

	/**
	 * Call once per `{block}`/`{define}` tag that opens a body; an anonymous or dynamically-named one gets no frame.
	 *
	 * @param string $name the statically resolved name
	 */
	public function enterBlockOrDefine(string $name): void
	{
		if ($name === '' || strpos($name, '$') !== false) {
			return;
		}

		$this->stack[] = ['name' => $name, 'bodyDepth' => $this->depth + 1];
	}

	/**
	 * Call once per token, after all other handling of it.
	 *
	 * @param bool $opensBody whether this token opens a body
	 */
	public function advance(bool $opensBody): void
	{
		if ($opensBody) {
			$this->depth++;
		}
	}

	public function depth(): int
	{
		return $this->depth;
	}

	/**
	 * Whether the current position sits directly at the innermost open named block/define body's own
	 * top level, not nested deeper inside an `{if}`/`{foreach}` within it.
	 */
	public function isAtOwnTopLevel(): bool
	{
		return $this->stack !== [] && $this->depth === $this->stack[array_key_last($this->stack)]['bodyDepth'];
	}

	/**
	 * @return array{name: string, bodyDepth: int}|null the innermost open named block/define, null outside of one
	 */
	public function currentFrame(): ?array
	{
		return $this->stack === [] ? null : $this->stack[array_key_last($this->stack)];
	}

}
