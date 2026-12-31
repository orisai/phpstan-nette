<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Reflection\ReflectionProvider;
use function array_keys;
use function array_map;
use function count;
use function in_array;
use function is_array;
use function strcasecmp;
use function strncmp;
use function strpos;
use function substr;

/**
 * The names an expression gives a component as they are written: literals, either arm of a condition, what a loop over a
 * written array goes through and class constants.
 */
final class WrittenNames
{

	/** The most names followed, as many as the component tree follows for one add. */
	public const LIMIT = 8;

	private const DEPTH = 5;

	/** What marks a class constant, a character no name of a component has. */
	private const CONSTANT = '&';

	private const VALUE = '';

	private const ITEMS = '[]';

	private const KEYS = '{}';

	private function __construct()
	{
	}

	/**
	 * @return non-empty-list<string>|null names and references to constants, which resolve() reads; null where it may be
	 *   another name or one of more than LIMIT
	 */
	public static function of(?Expr $name, FileBindings $bindings): ?array
	{
		$names = $name === null ? null : self::values($name, $bindings, 0);

		return $names === null || $names === [] || count($names) > self::LIMIT
			? null
			: array_map('strval', array_keys($names));
	}

	public static function isConstant(string $name): bool
	{
		return strncmp($name, self::CONSTANT, 1) === 0;
	}

	/**
	 * Whether every constant among the names of of() gives names.
	 *
	 * @param list<string> $names
	 */
	public static function areKnown(array $names, string $self, ReflectionProvider $reflectionProvider): bool
	{
		foreach ($names as $name) {
			if (self::isConstant($name) && self::resolve($name, $self, $reflectionProvider) === null) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The names of a constant.
	 *
	 * @param string $self the class the reference is written in
	 * @return array{list<string>, string|null}|null the names and the file they are written in; null where not known
	 */
	public static function resolve(string $constant, string $self, ReflectionProvider $reflectionProvider): ?array
	{
		$at = (int) strpos($constant, '::');
		$class = substr($constant, 1, $at - 1);
		$class = $class === 'self' ? $self : $class;
		$name = substr($constant, $at + 2);
		$kind = substr($name, -2);
		$kind = $kind === self::ITEMS || $kind === self::KEYS ? $kind : self::VALUE;
		$name = $kind === self::VALUE ? $name : substr($name, 0, -2);
		if (!$reflectionProvider->hasClass($class) || !$reflectionProvider->getClass($class)->hasConstant($name)) {
			return null;
		}

		$reflection = $reflectionProvider->getClass($class)->getConstant($name);
		$type = $reflection->getValueType();
		$types = [$type];
		if ($kind !== self::VALUE) {
			$arrays = $type->getConstantArrays();
			if (count($arrays) !== 1) {
				return null;
			}

			$types = $kind === self::KEYS ? $arrays[0]->getKeyTypes() : $arrays[0]->getValueTypes();
		}

		$names = [];
		foreach ($types as $one) {
			$written = ComponentPath::offsetNames($one);
			if (count($written) !== 1) {
				return null;
			}

			$names[$written[0]] = true;
		}

		return $names === [] || count($names) > self::LIMIT
			? null
			: [array_map('strval', array_keys($names)), $reflection->getDeclaringClass()->getFileName()];
	}

	/**
	 * @return array<string, true>|null
	 */
	private static function values(Expr $expr, FileBindings $bindings, int $depth): ?array
	{
		$literal = ComponentPath::offsetName($expr);
		if ($literal !== null) {
			return self::isConstant($literal) ? null : [$literal => true];
		}

		if ($depth > self::DEPTH) {
			return null;
		}

		$depth++;
		if ($expr instanceof ClassConstFetch) {
			$constant = self::constant($expr, self::VALUE);

			return $constant === null ? null : [$constant => true];
		}

		if ($expr instanceof Ternary) {
			return $expr->if === null ? null : self::each([$expr->if, $expr->else], $bindings, $depth);
		}

		if ($expr instanceof Match_) {
			$arms = [];
			foreach ($expr->arms as $arm) {
				if (!$arm->body instanceof Throw_) {
					$arms[] = $arm->body;
				}
			}

			return self::each($arms, $bindings, $depth);
		}

		if ($expr instanceof Concat) {
			return self::joined(
				self::values($expr->left, $bindings, $depth),
				self::values($expr->right, $bindings, $depth),
			);
		}

		if (FileBindings::isElement($expr) || FileBindings::isKey($expr)) {
			return self::items($expr->var, FileBindings::isKey($expr), $bindings, $depth);
		}

		$bound = $expr instanceof Variable ? $bindings->of($expr) : null;

		return is_array($bound) ? self::each($bound, $bindings, $depth) : null;
	}

	/**
	 * @param array<string, true>|null $starts
	 * @param array<string, true>|null $ends
	 * @return array<string, true>|null null where a part is a constant, whose value is not read here
	 */
	private static function joined(?array $starts, ?array $ends): ?array
	{
		if ($starts === null || $ends === null || count($starts) * count($ends) > self::LIMIT) {
			return null;
		}

		$joined = [];
		foreach (array_map('strval', array_keys($starts)) as $start) {
			foreach (array_map('strval', array_keys($ends)) as $end) {
				if (self::isConstant($start) || self::isConstant($end)) {
					return null;
				}

				$joined[$start . $end] = true;
			}
		}

		return $joined;
	}

	/**
	 * @param list<Expr> $exprs
	 * @return array<string, true>|null
	 */
	private static function each(array $exprs, FileBindings $bindings, int $depth): ?array
	{
		$names = [];
		foreach ($exprs as $expr) {
			$some = self::values($expr, $bindings, $depth);
			if ($some === null) {
				return null;
			}

			$names += $some;
		}

		return $names;
	}

	/**
	 * @return array<string, true>|null
	 */
	private static function items(Expr $array, bool $keys, FileBindings $bindings, int $depth): ?array
	{
		if ($depth > self::DEPTH) {
			return null;
		}

		$depth++;
		if ($array instanceof ClassConstFetch) {
			$constant = self::constant($array, $keys ? self::KEYS : self::ITEMS);

			return $constant === null ? null : [$constant => true];
		}

		if ($array instanceof Array_) {
			$items = [];
			foreach ($array->items as $item) {
				$written = $keys ? $item->key : $item->value;
				if ($written === null || $item->unpack || $item->byRef) {
					return null;
				}

				$items[] = $written;
			}

			return self::each($items, $bindings, $depth);
		}

		$bound = $array instanceof Variable && !$bindings->mayChangeItems($array) ? $bindings->of($array) : null;
		if (!is_array($bound)) {
			return null;
		}

		$names = [];
		foreach ($bound as $value) {
			$some = self::items($value, $keys, $bindings, $depth);
			if ($some === null) {
				return null;
			}

			$names += $some;
		}

		return $names;
	}

	/**
	 * @param self::VALUE|self::ITEMS|self::KEYS $kind
	 */
	private static function constant(ClassConstFetch $fetch, string $kind): ?string
	{
		if (!$fetch->class instanceof Name || !$fetch->name instanceof Identifier) {
			return null;
		}

		// A subclass may give another value to `static::NAME`.
		$class = $fetch->class->toString();
		if (in_array($fetch->class->toLowerString(), ['static', 'parent'], true)
			|| strcasecmp($fetch->name->toString(), 'class') === 0) {
			return null;
		}

		return self::CONSTANT . ($fetch->class->toLowerString() === 'self' ? 'self' : $class)
			. '::' . $fetch->name->toString() . $kind;
	}

}
