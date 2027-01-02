<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Presenter;

use function array_map;
use function array_shift;
use function explode;
use function implode;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function strpos;
use function strtr;

/**
 * The presenter names of a class under a presenter mapping, the reverse of PresenterFactory::formatPresenterClass().
 */
final class MaskedPresenterNames
{

	/** What the double star of a mask stands for. */
	private const DOUBLE_STAR = ['**' => '*\\*'];

	/**
	 * The names whose class may be the one given; which of them formats back to it is for the caller to ask.
	 *
	 * @param array<string, array{string, string, string}> $mapping
	 * @return list<string>
	 */
	public static function candidates(string $class, array $mapping): array
	{
		$names = [];
		foreach ($mapping as $module => [$base, $moduleMask, $presenterMask]) {
			if (strpos($presenterMask, '*') === false) {
				continue;
			}

			$modulePattern = strpos($moduleMask, '*') === false ? '(?!)' : self::pattern($moduleMask, 'module');
			$pattern = '#^' . preg_quote(ltrim($base, '\\'), '#') . "(?<modules>(?:$modulePattern)*)"
				. self::pattern($presenterMask, 'presenter') . '$#Di';
			if (preg_match($pattern, ltrim($class, '\\'), $matches) !== 1) {
				continue;
			}

			preg_match_all("#\\G$modulePattern#i", $matches['modules'], $modules);
			$names[] = implode(':', [
				...($module === '*' ? [] : [$module]),
				...($modules['module'] ?? []),
				$matches['presenter'],
			]);
		}

		return $names;
	}

	/**
	 * Every star of a mask stands for the same name.
	 */
	private static function pattern(string $mask, string $group): string
	{
		$parts = array_map(
			static fn (string $part): string => preg_quote($part, '#'),
			explode('*', strtr($mask, self::DOUBLE_STAR)),
		);

		return array_shift($parts) . "(?<$group>\\w+)" . implode("\\k<$group>", $parts);
	}

}
