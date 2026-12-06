<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use function array_keys;
use function count;
use function explode;
use function in_array;
use function spl_object_id;
use function strncmp;
use function strpos;
use function strtolower;
use function substr;

/**
 * @phpstan-type Marker array{string, string, list<string>|null, list<string>}
 * @phpstan-type Hand array{string, string, int, list<string>, bool}
 */
// Which objects a fact may act on (rulings of 2026-11-26): the methods a call the analysis sees may enter, and the
// instance each receiver or handed value is. An add or a hand-over in a method no call can enter does not happen (R2);
// one on a child of `$this`, on an object a factory creates, or on what a method's calls hand it belongs to those
// objects and is no reason for another instance of the class (R1, R3). Decided over the facts of every first-party file
// only: a run that read a file from the syntactic index cannot see its calls, and every fact stays a reason there.
final class Instances
{

	public const ANY = '*';

	private const MAX_DEPTH = 4;

	private bool $complete;

	/** @var array<string, true> */
	private array $named;

	/** @var array<string, array<string, true>> */
	private array $onThis;

	/** @var list<Marker> */
	private array $markers;

	/** @var array<string, array{array<string, true>, list<string>}> */
	private array $methods;

	/** @var array<string, list<array{string, int, list<string>, bool}>> */
	private array $hands;

	/** @var array<string, true> */
	private array $visible;

	/** @var array<string, bool> */
	private array $called = [];

	/** @var array<string, bool> */
	private array $tokensElsewhere = [];

	/** @var array<int, list<string>> */
	private array $tokens = [];

	/** @var array<string, list<string>> */
	private array $handed = [];

	/** @var array<int, bool> */
	private array $happening = [];

	/**
	 * @param array<string, true> $named
	 * @param array<string, array<string, true>> $onThis
	 * @param list<Marker> $markers
	 * @param array<string, array{array<string, true>, list<string>}> $methods
	 * @param array<string, list<array{string, int, list<string>, bool}>> $hands
	 * @param array<string, true> $visible
	 */
	public function __construct(
		bool $complete,
		array $named = [],
		array $onThis = [],
		array $markers = [],
		array $methods = [],
		array $hands = [],
		array $visible = []
	)
	{
		$this->complete = $complete;
		$this->named = $named;
		$this->onThis = $onThis;
		$this->markers = $markers;
		$this->methods = $methods;
		$this->hands = $hands;
		$this->visible = $visible;
	}

	public static function incomplete(): self
	{
		return new self(false);
	}

	public function isComplete(): bool
	{
		return $this->complete;
	}

	// The instances an add's receiver or a hand's value may be: `t` an object of the class of `$this`, `c` a child of
	// `$this` by its path, `f` an object a factory creates, `a` what a method's calls hand it at a position, ANY else.

	/**
	 * @return list<string>
	 */
	public static function tokensOf(ComponentAdd $add): array
	{
		$class = $add->getClass();
		$key = ComponentAddExtractor::key($class, $add->getMember());
		$tokens = [];
		foreach ($add->getOrigins() as $origin) {
			$kind = $origin[0] ?? '';
			if ($kind === 'this') {
				$token = 't';
			} elseif ($kind === 'child' && $class !== null) {
				$token = 'c ' . strtolower($class) . ' ' . $origin[1];
			} elseif ($kind === 'new' && $key !== '' && strpos($key, '::createcomponent') !== false) {
				$token = 'f ' . $key;
			} elseif (
				$kind === 'type'
				&& $key !== ''
				&& isset($origin[2])
				&& strncmp($origin[2], '#', 1) === 0
				&& count($origin) === 3
			) {
				$token = 'a ' . $key . ' ' . substr($origin[2], 1);
			} else {
				$token = self::ANY;
			}

			if (!in_array($token, $tokens, true)) {
				$tokens[] = $token;
			}
		}

		return $tokens;
	}

	// Whether the method holding the fact may run: false only for a method only a call the analysis sees can enter
	// (ComponentAdds::methodEntries()) that nothing names.
	public function happens(ComponentAdd $add): bool
	{
		if (!$this->complete) {
			return true;
		}

		$id = spl_object_id($add);
		if (isset($this->happening[$id])) {
			return $this->happening[$id];
		}

		$key = ComponentAddExtractor::key($add->getClass(), $add->getMember());
		if ($key === '') {
			return $this->happening[$id] = true;
		}

		[$class, $method] = explode('::', $key, 2);

		return $this->happening[$id] = !$this->eligible($class, $method) || $this->isCalled($class, $method, true);
	}

	// Whether every object the fact may act on is another than the child at the path of an object of the root class:
	// a child of `$this` under another path or of an unrelated class, an object another factory creates, what a
	// method's calls hand it where each of them is such an object.

	/**
	 * @param list<string> $rootAncestors the root class and its ancestors, lowercase
	 */
	public function elsewhere(ComponentAdd $add, string $prefix, array $rootAncestors): bool
	{
		if (!$this->complete) {
			return false;
		}

		$tokens = $this->tokens[spl_object_id($add)] ??= self::tokensOf($add);
		if ($tokens === []) {
			return false;
		}

		foreach ($tokens as $token) {
			if (!$this->tokenElsewhere($token, $prefix, $rootAncestors, 0)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param list<string> $rootAncestors
	 */
	private function tokenElsewhere(string $token, string $prefix, array $rootAncestors, int $depth): bool
	{
		$key = $token . "\0" . $prefix . "\0" . $rootAncestors[0] . "\0" . $depth;

		return $this->tokensElsewhere[$key] ??= $this->computeTokenElsewhere($token, $prefix, $rootAncestors, $depth);
	}

	/**
	 * @param list<string> $rootAncestors
	 */
	private function computeTokenElsewhere(string $token, string $prefix, array $rootAncestors, int $depth): bool
	{
		$parts = explode(' ', $token);
		switch ($parts[0]) {
			case 'c':
				return $parts[2] !== $prefix || !$this->related($parts[1], $rootAncestors);
			case 'f':
				[$class, $factory] = explode('::', $parts[1], 2);
				if ($factory === 'createcomponent' || $this->isCalled($class, $factory, true)) {
					return false;
				}

				$first = explode('-', $prefix)[0];
				$expected = ContainerLazyRead::factoryMethodFor($first);

				return $expected === null
					|| strtolower($expected) !== $factory
					|| !$this->related($class, $rootAncestors);
			case 'a':
				if ($depth >= self::MAX_DEPTH) {
					return false;
				}

				[$class, $method] = explode('::', $parts[1], 2);
				if (!$this->eligible($class, $method) || $this->isCalled($class, $method, false)) {
					return false;
				}

				foreach ($this->handedTo($class, $method, (int) $parts[2]) as $inner) {
					if (!$this->tokenElsewhere($inner, $prefix, $rootAncestors, $depth + 1)) {
						return false;
					}
				}

				return true;
			default:
				return false;
		}
	}

	// The instances the calls of a method hand it at a position, every call on another receiver and those on `$this` of
	// a related class.

	/**
	 * @return list<string>
	 */
	private function handedTo(string $class, string $method, int $position): array
	{
		$key = $class . '::' . $method . "\0" . $position;
		if (isset($this->handed[$key])) {
			return $this->handed[$key];
		}

		$tokens = [];
		foreach ($this->hands[$method] ?? [] as [$caller, $at, $handed, $onThis]) {
			if (($at !== $position && $at !== -1) || ($onThis && !$this->classesRelated($caller, $class))) {
				continue;
			}

			foreach ($handed as $token) {
				$tokens[$token] = true;
			}
		}

		return $this->handed[$key] = array_keys($tokens);
	}

	private function eligible(string $class, string $method): bool
	{
		return isset($this->methods[$class][0][$method]);
	}

	// Whether something may call the method otherwise than by a call whose arguments the facts hand — a first-class
	// callable, a string or a property naming it, a marker that may reach its class —, and with $calls also by such a
	// call: on `$this` of a related class, or on another receiver.
	private function isCalled(string $class, string $method, bool $calls): bool
	{
		$key = $class . '::' . $method . ($calls ? '+' : '');
		if (isset($this->called[$key])) {
			return $this->called[$key];
		}

		$called = isset($this->named[$method]);
		$accessor = strncmp($method, 'get', 3) === 0 || strncmp($method, 'is', 2) === 0 || strncmp(
			$method,
			'set',
			3,
		) === 0;
		$ancestors = $this->methods[$class][1] ?? [$class];
		foreach ($called ? [] : $this->markers as [, $kind, $classes, $markerAncestors]) {
			if ($kind === 'p' && !$accessor) {
				continue;
			}

			if ($classes === null || in_array($class, $markerAncestors, true)) {
				$called = true;

				break;
			}

			foreach ($classes as $markerClass) {
				if (in_array($markerClass, $ancestors, true)) {
					$called = true;

					break 2;
				}
			}
		}

		if (!$called && $calls) {
			$called = isset($this->visible[$method]);
		}

		if (!$called && $calls) {
			foreach ($this->onThis as $caller => $names) {
				if (isset($names[$method]) && $this->classesRelated($caller, $class)) {
					$called = true;

					break;
				}
			}
		}

		return $this->called[$key] = $called;
	}

	/**
	 * @param list<string> $rootAncestors
	 */
	private function related(string $class, array $rootAncestors): bool
	{
		if (in_array($class, $rootAncestors, true)) {
			return true;
		}

		$ancestors = $this->methods[$class][1] ?? null;

		return $ancestors === null || in_array($rootAncestors[0], $ancestors, true);
	}

	private function classesRelated(string $left, string $right): bool
	{
		$leftAncestors = $this->methods[$left][1] ?? null;
		$rightAncestors = $this->methods[$right][1] ?? null;

		return $leftAncestors === null
			|| $rightAncestors === null
			|| in_array($left, $rightAncestors, true)
			|| in_array($right, $leftAncestors, true);
	}

	// A fact's hand to a method by its name: the class making the call, the method, the position (-1 for a named or
	// unpacked argument), the instances handed, and whether the call is on `$this`, `self`, `static` or `parent`.

	/**
	 * @return Hand|null
	 */
	public static function handOf(ComponentAdd $add): ?array
	{
		if ($add->getKind() !== ComponentAdd::HAND || ($add->getOrigins()[0][0] ?? '') === 'arr') {
			return null;
		}

		$callee = $add->getCallee();
		$class = $add->getClass();
		if (($callee[0] ?? '') === 'method') {
			$method = $callee[1];
			$onThis = ($callee[2] ?? '') === 'this' && count($callee) === 3 && $class !== null;
		} elseif (($callee[0] ?? '') === 'static') {
			$method = $callee[2];
			$onThis = in_array(strtolower($callee[1]), ['self', 'static', 'parent'], true) && $class !== null;
		} else {
			return null;
		}

		$position = $add->getPosition();

		return [
			strtolower((string) $class),
			strtolower($method),
			$position >= 0 ? $position : -1,
			self::tokensOf($add),
			$onThis,
		];
	}

}
