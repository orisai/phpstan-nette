<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

// The methods a DI configuration may call (`setup:`, a factory `@x::make()`), by name, lowercase: those a compiled
// container calls where a container loader is configured, otherwise every identifier the first-party `.neon` files
// spell.
interface ConfiguredCalls
{

	/**
	 * @return array<string, true>
	 */
	public function methodNames(): array;

	// What the names are read from, for the result cache.
	public function digest(): string;

}
