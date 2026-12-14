<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use function array_key_exists;
use function array_keys;
use function ltrim;
use function sha1_file;

/**
 * The narrowing store lookup every capture consumer goes through.
 */
final class CapturedOverlay
{

	private SiteScopeStore $store;

	private bool $enabled;

	/** @var array<string, string> */
	private array $includerShaCache = [];

	public function __construct(SiteScopeStore $store, bool $enabled)
	{
		$this->store = $store;
		$this->enabled = $enabled;
	}

	/**
	 * Replaces edge-provided types with the ones a prior run captured, never adding a name the edge does not provide.
	 *
	 * @param array<string, string> $vars
	 * @param array<string, string> $namedKeys
	 * @return array{vars: array<string, string>, namedKeys: array<string, string>, overlaidNames: array<string, true>} `overlaidNames`: the names this call replaced
	 */
	public function overlay(
		array $vars,
		array $namedKeys,
		string $includerRel,
		string $includerAbsolute,
		int $latteLine,
		string $rawTarget,
		string $contextHash
	): array
	{
		$slice = $this->getSlice($includerRel, $includerAbsolute, $latteLine, $rawTarget, $contextHash);
		if ($slice === null) {
			return ['vars' => $vars, 'namedKeys' => $namedKeys, 'overlaidNames' => []];
		}

		$overlaidNames = [];

		foreach ($slice['vars'] as $name => $type) {
			if (array_key_exists($name, $vars)) {
				$vars[$name] = self::sameType($vars[$name], $type) ? $vars[$name] : $type;
				$overlaidNames[$name] = true;
			}
		}

		foreach ($slice['args'] as $name => $type) {
			if (array_key_exists($name, $namedKeys)) {
				$vars[$name] = self::sameType($namedKeys[$name], $type) ? $namedKeys[$name] : $type;
				$namedKeys[$name] = $vars[$name];
				$overlaidNames[$name] = true;
			}
		}

		return ['vars' => $vars, 'namedKeys' => $namedKeys, 'overlaidNames' => $overlaidNames];
	}

	/**
	 * Whether the types are equal modulo a leading backslash; an equal capture keeps the edge's spelling.
	 */
	private static function sameType(string $provided, string $captured): bool
	{
		return ltrim($provided, '\\') === ltrim($captured, '\\');
	}

	/**
	 * The captured slice of a site; with narrowing off the store is never read.
	 *
	 * @param array<string, string> $declaredNames names declared at the target, stripped from the slice
	 * @return array{sha: string, vars: array<string, string>, args: array<string, string>}|null
	 */
	public function getSlice(
		string $includerRel,
		string $includerAbsolute,
		int $latteLine,
		string $rawTarget,
		string $contextHash,
		array $declaredNames = []
	): ?array
	{
		if (!$this->enabled) {
			return null;
		}

		$slice = $this->store->get(
			SiteScopeStore::key($includerRel, $latteLine, $rawTarget, $contextHash),
			$this->includerSha($includerAbsolute),
		);

		if ($slice === null || $declaredNames === []) {
			return $slice;
		}

		foreach (array_keys($declaredNames) as $name) {
			unset($slice['vars'][$name], $slice['args'][$name]);
		}

		return $slice;
	}

	/**
	 * The includer's content hash, an empty string (matching no store entry) when it cannot be read.
	 */
	public function includerSha(string $includerAbsolute): string
	{
		if (isset($this->includerShaCache[$includerAbsolute])) {
			return $this->includerShaCache[$includerAbsolute];
		}

		$sha = sha1_file($includerAbsolute);

		return $this->includerShaCache[$includerAbsolute] = $sha === false ? '' : $sha;
	}

}
