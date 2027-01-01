<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Forms;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use function array_slice;
use function count;
use function preg_match;
use function preg_replace;
use function strlen;
use function substr;
use function trim;

/** The component an existence check (`{ifset $form['x']}`) names, and the references it covers. */
final class ExistenceGuard
{

	/** Any variable with an offset: a {formContainer} body may check through a local other than `$form`. */
	private const RECEIVER_PATTERN = '~^\\$[a-zA-Z_][a-zA-Z0-9_]*(?=\\s*\\[)~';

	private const CONDITION_PATTERN = '~^\\s*\\\\?isset\\s*\\((?<checked>[^()]*)\\)\\s*$~i';

	private const INSTANCE_PATTERN = '~^\\s*(?<checked>[^()!]*?)'
		. '(?:\\s*->\\s*getComponent\\s*\\(\\s*(?<name>\'[^\']*\'|"[^"$]*")\\s*(?:,\\s*(?:true|false)\\s*)?\\))?'
		. '\\s+instanceof\\s+[\\\\a-zA-Z0-9_]+\\s*$~Di';

	private const OFFSET_PATTERN = '~^\\s*\\[\\s*(?:\'([^\']*)\'|"([^"]*)")\\s*\\]~';

	private function __construct()
	{
	}

	/**
	 * What a condition that is one isset() or instanceof of a component of literal names checks, null for any other.
	 */
	public static function checkedBy(string $condition): ?string
	{
		if (preg_match(self::CONDITION_PATTERN, $condition, $matches) === 1) {
			$checked = $matches['checked'];
		} elseif (preg_match(self::INSTANCE_PATTERN, $condition, $matches) === 1) {
			$checked = $matches['checked'] . (isset($matches['name']) ? '[' . $matches['name'] . ']' : '');
		} else {
			return null;
		}

		return self::isComponentCheck($checked) && self::pathOf($checked) !== null ? $checked : null;
	}

	/**
	 * The name of the variable the check reads the component from.
	 */
	public static function receiverOf(string $expression): ?string
	{
		return preg_match(self::RECEIVER_PATTERN, trim($expression), $matches) === 1
			? substr($matches[0], 1)
			: null;
	}

	/** Whether the check can name a component of the form; `{ifset $var}`, `{ifset #block}` or `$item->x` cannot. */
	public static function isComponentCheck(string $expression): bool
	{
		return preg_match(self::RECEIVER_PATTERN, trim($expression)) === 1;
	}

	/**
	 * The literal component path the check names, relative to the form: `$form['a']['b']` and `$form['a-b']` both read
	 * ['a', 'b'].
	 *
	 * @return list<string>|null null when the path cannot be read, which makes the guard cover everything it encloses
	 */
	public static function pathOf(string $expression): ?array
	{
		$rest = trim((string) preg_replace(self::RECEIVER_PATTERN, '', trim($expression), 1));

		$path = [];
		while ($rest !== '') {
			if (preg_match(self::OFFSET_PATTERN, $rest, $matches) !== 1) {
				return null;
			}

			$literal = ($matches[2] ?? '') !== '' ? $matches[2] : $matches[1];
			$name = ComponentNameSyntax::literalName($literal);
			if ($name === null) {
				return null;
			}

			foreach (ComponentPath::split($name) as $segment) {
				$path[] = $segment;
			}

			$rest = trim((string) substr($rest, strlen($matches[0])));
		}

		return $path === [] ? null : $path;
	}

	/**
	 * Whether a guard may name the component of a reference outside every form, the containers around the place it is
	 * rendered at unknown: its path is a suffix of the reference's path or ends with it.
	 *
	 * @param list<list<string>|null> $guards
	 * @param list<string> $containerPath
	 */
	public static function mayCover(array $guards, array $containerPath, ?string $name): bool
	{
		if (self::covers($guards, $containerPath, $name)) {
			return true;
		}

		if ($name === null) {
			return false;
		}

		$reference = [...$containerPath, ...ComponentPath::split($name)];
		foreach ($guards as $guard) {
			if ($guard !== null && array_slice($guard, -count($reference)) === $reference) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a guard names the reference's component: its path is a suffix of the reference's full path.
	 *
	 * @param list<list<string>|null> $guards
	 * @param list<string> $containerPath
	 */
	public static function covers(array $guards, array $containerPath, ?string $name): bool
	{
		$reference = $name === null ? null : [...$containerPath, ...ComponentPath::split($name)];

		foreach ($guards as $guard) {
			if ($guard === null) {
				return true;
			}

			if ($reference === null || count($guard) > count($reference)) {
				continue;
			}

			if (array_slice($reference, -count($guard)) === $guard) {
				return true;
			}
		}

		return false;
	}

}
