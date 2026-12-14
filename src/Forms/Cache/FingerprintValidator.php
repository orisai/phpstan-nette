<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Cache;

/**
 * Resolves the current contributor fingerprint of an interprocedural key, for DependencyRecorder to validate an entry.
 */
interface FingerprintValidator
{

	/**
	 * The contributor fingerprint for $ipKey computed from the current universe.
	 *
	 * @return string|null null when the universe cannot be enumerated or folded, which invalidates the entry
	 */
	public function currentFingerprint(string $ipKey): ?string;

}
