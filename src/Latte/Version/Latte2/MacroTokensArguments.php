<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte2;

use Latte\MacroTokens;
use OriPhpstan\Nette\Latte\Includes\TagArgument;
use function array_slice;
use function in_array;
use function ltrim;
use function strpos;
use function trim;

// The MacroTokens grammar every Latte 2 consumer of an argument list used to run itself:
// `name: expr` / `name => expr` pairs, `(expand)` and `...` spreads, items keyed by a string literal
// or an expression (`$k => expr`) and bare expressions, comma-separated at depth 0. A symbol not
// followed by `=>`/`:` is the start of a bare expression.
final class MacroTokensArguments
{

	private function __construct()
	{
	}

	/**
	 * @return list<TagArgument>
	 */
	public static function parse(string $argsSource): array
	{
		$tokens = new MacroTokens($argsSource);
		$args = [];

		while ($tokens->isNext(...MacroTokens::SIGNIFICANT)) {
			if ($tokens->nextValue('(expand)', '...') !== null) {
				$unpacked = trim($tokens->joinUntilSameDepth(','));
				$tokens->nextToken(',');
				$args[] = new TagArgument(null, $unpacked, true, self::classified(null, $unpacked)->getVariable());

				continue;
			}

			$name = $tokens->nextValue(MacroTokens::T_SYMBOL);
			$isNamed = $name !== null && ($tokens->nextToken('=>') !== null || $tokens->nextToken(':') !== null);
			$rest = trim($tokens->joinUntilSameDepth(','));
			$tokens->nextToken(',');

			$args[] = $isNamed
				? self::classified($name, $rest)
				: self::keyedOrBare($name === null ? $rest : trim($name . ' ' . $rest));
		}

		return $args;
	}

	private static function keyedOrBare(string $expr): TagArgument
	{
		$tokens = (new MacroTokens($expr))->tokens;
		$depth = 0;
		$arrow = null;
		foreach ($tokens as $i => [$value]) {
			if (in_array($value, ['(', '[', '{'], true)) {
				$depth++;
			} elseif (in_array($value, [')', ']', '}'], true)) {
				$depth--;
			} elseif ($depth === 0 && $value === '=>') {
				$arrow = $i;

				break;
			}
		}

		if ($arrow === null) {
			return self::classified(null, $expr);
		}

		$keySource = '';
		foreach (array_slice($tokens, 0, $arrow) as [$value]) {
			$keySource .= $value;
		}

		$valueSource = '';
		foreach (array_slice($tokens, $arrow + 1) as [$value]) {
			$valueSource .= $value;
		}

		$keySource = trim($keySource);
		$keyTokens = new MacroTokens($keySource);
		$keyTokens->nextToken(...MacroTokens::SIGNIFICANT);
		$singleKey = !$keyTokens->isNext(...MacroTokens::SIGNIFICANT);
		if ($singleKey && $keyTokens->isCurrent(MacroTokens::T_STRING)) {
			$name = TagArgument::constantKey($keySource);
			if ($name !== null) {
				return self::classified($name, trim($valueSource));
			}
		}

		$value = self::classified(null, trim($valueSource));

		return new TagArgument(
			null,
			$value->getSource(),
			false,
			$value->getVariable(),
			$value->getLiteralType(),
			$keySource,
			$singleKey && $keyTokens->isCurrent(MacroTokens::T_VARIABLE) ? ltrim($keySource, '$') : null,
		);
	}

	private static function classified(?string $name, string $expr): TagArgument
	{
		$tokens = new MacroTokens($expr);
		if ($tokens->nextToken(...MacroTokens::SIGNIFICANT) === null) {
			return new TagArgument($name, $expr, false);
		}

		$isSingleToken = !$tokens->isNext(...MacroTokens::SIGNIFICANT);
		if ($tokens->isCurrent(MacroTokens::T_VARIABLE)) {
			return new TagArgument(
				$name,
				$expr,
				false,
				$isSingleToken ? ltrim((string) $tokens->currentValue(), '$') : null,
			);
		}

		return new TagArgument($name, $expr, false, null, $isSingleToken ? self::literalType($tokens) : null);
	}

	/**
	 * @return TagArgument::LITERAL_*|null
	 */
	private static function literalType(MacroTokens $tokens): ?string
	{
		if ($tokens->isCurrent(MacroTokens::T_NUMBER)) {
			return strpos((string) $tokens->currentValue(), '.') === false
				? TagArgument::LITERAL_INT
				: TagArgument::LITERAL_FLOAT;
		}

		if ($tokens->isCurrent(MacroTokens::T_STRING)) {
			return TagArgument::LITERAL_STRING;
		}

		if ($tokens->isCurrent('true', 'TRUE', 'false', 'FALSE')) {
			return TagArgument::LITERAL_BOOL;
		}

		if ($tokens->isCurrent('null', 'NULL')) {
			return TagArgument::LITERAL_NULL;
		}

		return null;
	}

}
