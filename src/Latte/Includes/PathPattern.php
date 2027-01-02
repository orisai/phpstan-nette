<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use PhpParser\Error;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_merge;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function implode;
use function is_string;
use function preg_match;
use function preg_quote;
use function preg_replace;
use function strncmp;
use function strpos;
use function trim;

/**
 * The paths an include target computed at runtime may name: the literal parts of its expression around the values.
 */
final class PathPattern
{

	/** Encloses the name of the variable a value of the path is read from, `Class::NAME` or `::NAME` of a constant, empty for any other value. */
	private const VALUE = "\0";

	private const MAX_ALTERNATIVES = 64;

	private static ?Parser $parser = null;

	private function __construct()
	{
	}

	/**
	 * The alternatives of the PHP expression, each a path with its values marked.
	 *
	 * @return list<string>
	 */
	public static function ofExpression(string $php): array
	{
		self::$parser ??= (new ParserFactory())->createForNewestSupportedVersion();
		try {
			$statements = self::$parser->parse('<?php ' . $php . ';');
		} catch (Error $e) {
			return [];
		}

		$statement = $statements[0] ?? null;

		return $statement instanceof Expression ? self::alternatives($statement->expr) : [];
	}

	/**
	 * The templates the target may name by the text around its values.
	 *
	 * @param list<string> $patterns those without text name nothing; one starting with a value counts from any directory where more than the extension follows
	 * @param array<string, list<string>> $constants variable => every string it may be
	 * @param list<string> $templates project-relative
	 * @return list<string>
	 */
	public static function matching(array $patterns, array $constants, string $template, array $templates): array
	{
		$expressions = [];
		foreach (self::withConstants($patterns, $constants) as $pattern) {
			$text = (string) preg_replace('~\0[^\0]*\0~', '', $pattern);
			if ($text === '') {
				continue;
			}

			$expressions[] = self::expression(IncludePath::normalize($template, $pattern));
			$tail = explode(self::VALUE, $pattern);
			if (
				strncmp($pattern, self::VALUE, 1) === 0
				&& preg_match(
					'~\w~',
					(string) preg_replace('~\.latte$~D', '', $text),
				) === 1
			) {
				unset($tail[0], $tail[1]);
				$expressions[] = '.*' . self::expression(implode(self::VALUE, $tail));
			}
		}

		if ($expressions === []) {
			return [];
		}

		$expression = '~^(?:' . implode('|', $expressions) . ')$~Ds';
		$matching = [];
		foreach ($templates as $candidate) {
			if ($candidate !== $template && preg_match($expression, $candidate) === 1) {
				$matching[] = $candidate;
			}
		}

		return $matching;
	}

	/**
	 * The one path the patterns name, null where a value is left or there are several.
	 *
	 * @param list<string> $patterns
	 * @param array<string, list<string>> $constants
	 */
	public static function exact(array $patterns, array $constants = []): ?string
	{
		$paths = self::withConstants($patterns, $constants);

		return count($paths) === 1 && strpos($paths[0], self::VALUE) === false ? $paths[0] : null;
	}

	/**
	 * Whether the name of a template or a block is known at runtime only.
	 *
	 * @param list<string> $patterns of the word
	 */
	public static function isComputed(string $word, array $patterns): bool
	{
		return strpos($word, '$') !== false
			|| strpos($word, '(') !== false
			|| (
				$patterns !== []
				&& self::exact($patterns) === null
				// A literal holding a null byte, which no pattern does, is written out still.
				&& preg_match('~^(?:\'[^\']*\'|"[^"]*")$~D', trim($word)) !== 1
			);
	}

	public static function isConstant(string $name): bool
	{
		return strpos($name, '::') !== false;
	}

	/**
	 * @return list<string> the variables and constants whose strings make the paths exact
	 */
	public static function variables(string $pattern): array
	{
		$names = [];
		foreach (explode(self::VALUE, $pattern) as $i => $part) {
			if ($i % 2 === 1 && $part !== '') {
				$names[$part] = true;
			}
		}

		return array_map('strval', array_keys($names));
	}

	/**
	 * @param list<string> $patterns
	 * @param array<string, list<string>> $constants
	 * @return list<string>
	 */
	private static function withConstants(array $patterns, array $constants): array
	{
		$written = [];
		foreach ($patterns as $pattern) {
			$alternatives = [$pattern];
			foreach (self::variables($pattern) as $name) {
				if (
					!array_key_exists($name, $constants)
					|| count($alternatives) * count(
						$constants[$name],
					) > self::MAX_ALTERNATIVES
				) {
					continue;
				}

				$replaced = [];
				foreach ($alternatives as $alternative) {
					foreach ($constants[$name] as $constant) {
						$replaced[] = implode($constant, explode(self::VALUE . $name . self::VALUE, $alternative));
					}
				}

				$alternatives = $replaced;
			}

			$written = [...$written, ...$alternatives];
		}

		return $written;
	}

	private static function expression(string $pattern): string
	{
		$expression = '';
		foreach (explode(self::VALUE, $pattern) as $i => $part) {
			$expression .= $i % 2 === 1 ? '.*' : preg_quote($part, '~');
		}

		return $expression;
	}

	/**
	 * @return non-empty-list<string>
	 */
	private static function alternatives(Expr $expr): array
	{
		if ($expr instanceof String_) {
			return [$expr->value];
		}

		if ($expr instanceof Int_) {
			return [(string) $expr->value];
		}

		if ($expr instanceof Variable) {
			return [self::VALUE . (is_string($expr->name) ? $expr->name : '') . self::VALUE];
		}

		if (
			$expr instanceof ClassConstFetch
			&& $expr->class instanceof Name
			&& !$expr->class->isSpecialClassName()
			&& $expr->name instanceof Identifier
		) {
			return [self::VALUE . $expr->class->toString() . '::' . $expr->name->toString() . self::VALUE];
		}

		if ($expr instanceof ConstFetch) {
			return [self::VALUE . '::' . $expr->name->toString() . self::VALUE];
		}

		if ($expr instanceof InterpolatedString) {
			$joined = [''];
			foreach ($expr->parts as $part) {
				$joined = self::joined(
					$joined,
					$part instanceof InterpolatedStringPart ? [$part->value] : self::alternatives($part),
				);
			}

			return $joined;
		}

		if ($expr instanceof Concat) {
			return self::joined(self::alternatives($expr->left), self::alternatives($expr->right));
		}

		if ($expr instanceof Ternary && $expr->if !== null) {
			return self::either([self::alternatives($expr->if), self::alternatives($expr->else)]);
		}

		if ($expr instanceof Coalesce) {
			return self::either([self::alternatives($expr->left), self::alternatives($expr->right)]);
		}

		if ($expr instanceof Match_ && $expr->arms !== []) {
			return self::either(array_map(
				static fn ($arm): array => self::alternatives($arm->body),
				array_values($expr->arms),
			));
		}

		return [self::VALUE . self::VALUE];
	}

	/**
	 * @param non-empty-list<string> $left
	 * @param non-empty-list<string> $right
	 * @return non-empty-list<string>
	 */
	private static function joined(array $left, array $right): array
	{
		if (count($left) * count($right) > self::MAX_ALTERNATIVES) {
			return [self::VALUE . self::VALUE];
		}

		$joined = [];
		foreach ($left as $start) {
			foreach ($right as $end) {
				$joined[] = $start . $end;
			}
		}

		return $joined;
	}

	/**
	 * @param non-empty-list<non-empty-list<string>> $alternatives
	 * @return non-empty-list<string>
	 */
	private static function either(array $alternatives): array
	{
		return array_values(array_unique(array_merge(...$alternatives)));
	}

}
