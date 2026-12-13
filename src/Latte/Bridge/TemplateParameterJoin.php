<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use function array_diff;
use function array_keys;

// A render of a template object a method received in a parameter, where every call of the method is written
// (RenderContextFact::getCallers()), is each caller's render of what it passes: where every one of those calls is made
// by a way into a renderer's code passing a template object the trace follows (RenderContextFact::getPassedAt()), the
// renders of those ways are the method's, and its own is no other way to the template. A method no call reaches renders
// nothing.
final class TemplateParameterJoin
{

	/**
	 * @template TKey of array-key
	 * @param array<TKey, array{string, RenderContextFact}> $contexts
	 * @return array<TKey, array{string, RenderContextFact}>
	 */
	public static function joined(array $contexts): array
	{
		$passed = [];
		foreach ($contexts as [, $context]) {
			$site = $context->getPassedAt();
			if ($site !== null) {
				$passed[$site] = true;
			}
		}

		$kept = [];
		foreach ($contexts as $key => $entry) {
			$callers = $entry[1]->getCallers();
			if ($callers === null || $callers === [] || array_diff($callers, array_keys($passed)) !== []) {
				$kept[$key] = $entry;
			}
		}

		return $kept;
	}

}
