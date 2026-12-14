<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use function array_diff;
use function array_keys;
use function in_array;

/**
 * A method's render of a template object it received in a parameter, joined over its written callers: each caller's
 * render of what it passes; a method no call reaches renders nothing.
 */
final class TemplateParameterJoin
{

	/**
	 * @template TKey of array-key
	 * @param array<TKey, array{string, RenderContextFact}> $contexts
	 * @return array<TKey, array{string, RenderContextFact}>
	 */
	public static function joined(array $contexts): array
	{
		$covered = self::covered($contexts);
		$kept = [];
		foreach ($contexts as $key => $entry) {
			if (!in_array($key, $covered, true)) {
				$kept[$key] = $entry;
			}
		}

		return $kept;
	}

	/**
	 * The renders passing a template object to a method rendering what its callers pass that is still a way to the
	 * template of its own, each with the site of its call and the method's render.
	 *
	 * @template TKey of array-key
	 * @param array<TKey, array{string, RenderContextFact}> $contexts
	 * @return list<array{string, RenderContextFact, RenderContextFact}>
	 */
	public static function genericCallers(array $contexts): array
	{
		$covered = self::covered($contexts);
		$callers = [];
		foreach ($contexts as $key => [, $method]) {
			$generic = $method->getGeneric();
			if ($generic === null || in_array($key, $covered, true)) {
				continue;
			}

			foreach ($contexts as [, $caller]) {
				$site = $caller->getPassedAt();
				if ($site !== null && in_array($site, $generic, true)) {
					$callers[] = [$site, $caller, $method];
				}
			}
		}

		return $callers;
	}

	/**
	 * @template TKey of array-key
	 * @param array<TKey, array{string, RenderContextFact}> $contexts
	 * @return list<TKey>
	 */
	private static function covered(array $contexts): array
	{
		$passed = [];
		foreach ($contexts as [, $context]) {
			$site = $context->getPassedAt();
			if ($site !== null) {
				$passed[$site] = true;
			}
		}

		$covered = [];
		foreach ($contexts as $key => [, $context]) {
			$callers = $context->getCallers();
			if ($callers !== null && $callers !== [] && array_diff($callers, array_keys($passed)) === []) {
				$covered[] = $key;
			}
		}

		return $covered;
	}

}
