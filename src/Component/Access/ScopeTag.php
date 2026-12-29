<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Support\Tag\TagOperands;
use PHPStan\Analyser\NameScope;
use function count;
use function explode;
use function implode;
use function in_array;
use function ltrim;
use function preg_match;
use function preg_split;
use function sprintf;
use const PREG_SPLIT_NO_EMPTY;

/**
 * `@orisai-nette-component-scope <actor>[|<actor>...] <action>[|<action>...] [<path> [<class>]]` on a component class.
 */
final class ScopeTag
{

	public const Name = '@orisai-nette-component-scope';

	private const Syntax = '<actor>[|<actor>...] <action>[|<action>...] [<path> [<class>]]';

	private const Actors = [Actor::PARENT, Actor::SUBCLASS, Actor::ANYONE];

	private const Actions = [
		Action::ADD,
		Action::REMOVE,
		Action::CHANGE,
		Action::WRITE,
		Action::READ,
		Action::HANDLE,
		Action::ANY,
	];

	private function __construct()
	{
	}

	/**
	 * The lines of a docblock that are valid.
	 *
	 * @param NameScope|null $names what the names of classes in it are relative to, null for none
	 * @return list<ScopeLine>
	 */
	public static function linesOf(string $docComment, ?NameScope $names): array
	{
		$lines = [];
		foreach (TagOperands::all(self::Name, $docComment) as $operands) {
			if (self::violation($operands) === null) {
				$lines[] = self::line($operands, $names);
			}
		}

		return $lines;
	}

	/**
	 * @return string|null why the operands are not valid, null where they are
	 */
	public static function violation(string $operands): ?string
	{
		if (preg_match('~\s\||\|\s~', $operands) === 1) {
			return 'names are joined by | without spaces';
		}

		$words = self::words($operands);
		if (count($words) < 2 || count($words) > 4) {
			return 'it must be ' . self::Syntax;
		}

		$violation = self::listViolation($words[0], self::Actors, 'actor')
			?? self::listViolation($words[1], self::Actions, 'action');
		if ($violation !== null) {
			return $violation;
		}

		foreach (ComponentPath::split($words[2] ?? 'any') as $segment) {
			if (!ComponentPath::isValidSegment($segment)) {
				return sprintf("'%s' is no path of component names joined by -", $words[2] ?? '');
			}
		}

		if (!isset($words[3])) {
			return null;
		}

		if (preg_match(
			'~^\\\\?[a-z_\x80-\xff][\w\x80-\xff]*(?:\\\\[a-z_\x80-\xff][\w\x80-\xff]*)*$~iD',
			$words[3],
		) !== 1) {
			return sprintf("'%s' is no class name", $words[3]);
		}

		return in_array(Action::ADD, explode('|', $words[1]), true)
			? null
			: 'a class goes with the action add only';
	}

	/**
	 * @param string $operands valid ones
	 * @param NameScope|null $names what the name of a class in them is relative to, null for none
	 */
	public static function line(string $operands, ?NameScope $names): ScopeLine
	{
		$words = self::words($operands);
		/** @var non-empty-list<Actor::*> $actors */
		$actors = explode('|', $words[0]);
		/** @var non-empty-list<Action::*> $actions */
		$actions = explode('|', $words[1]);

		$class = $words[3] ?? null;

		return new ScopeLine(
			$actors,
			$actions,
			isset($words[2]) ? ComponentPath::split($words[2]) : [],
			$class === null ? null : ltrim($names === null ? $class : $names->resolveStringName($class), '\\'),
		);
	}

	/**
	 * @return list<string>
	 */
	private static function words(string $operands): array
	{
		$words = preg_split('~\s+~', $operands, -1, PREG_SPLIT_NO_EMPTY);

		return $words === false ? [] : $words;
	}

	/**
	 * @param list<string> $known
	 */
	private static function listViolation(string $list, array $known, string $kind): ?string
	{
		$seen = [];
		foreach (explode('|', $list) as $name) {
			if (!in_array($name, $known, true)) {
				return sprintf("'%s' is no %s, one of %s", $name, $kind, implode(', ', $known));
			}

			if (isset($seen[$name])) {
				return sprintf("the %s '%s' is written twice", $kind, $name);
			}

			$seen[$name] = true;
		}

		return null;
	}

}
