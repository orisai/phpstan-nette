<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use function preg_match;
use function str_replace;

/**
 * A shape mismatch that differs only by the accepted set of a single-choice control, which nette/forms 3.3.2 widened to
 * any scalar or Stringable.
 */
final class ChoiceAcceptedSet
{

	private const BEFORE_332 = 'BackedEnum|int|string|null';

	private const FROM_332 = 'BackedEnum|bool|float|int|string|Stringable|null';

	public static function isWidenedOnly(string $assertMessage): bool
	{
		if (
			!InstalledVersionsGuard::satisfies('nette/forms', '>=3.3.2')
			|| preg_match('~\nexpected:\n(.*)\nactual:\n(.*)$~s', $assertMessage, $match) !== 1
		) {
			return false;
		}

		$widened = $match[1];
		foreach (['SelectBox', 'RadioList'] as $class) {
			$widened = str_replace(
				'Controls\\' . $class . '<' . self::BEFORE_332 . ',',
				'Controls\\' . $class . '<' . self::FROM_332 . ',',
				$widened,
			);
		}

		return $widened !== $match[1] && $widened === $match[2];
	}

}
