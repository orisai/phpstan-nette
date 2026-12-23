<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte2;

use Latte\Token;
use OriPhpstan\Nette\Latte\Includes\PairedTags;
use function in_array;
use function trim;

/**
 * Whether a Latte 2 token opens or closes a body, which the vendor states only for {tag/}: AUTO_EMPTY tags and
 * the {_ '...'} shorthand are resolved inside its compiler.
 */
final class MacroPairing
{

	/** Tags registered with Macro::AUTO_EMPTY, resolved by lookahead in Compiler::processMacroTag(). */
	private const AUTO_EMPTY_TAGS = ['label'];

	/** Latte\Parser::N_PREFIX, inlined as it is internal. */
	public const N_ATTRIBUTE_PREFIX = 'n:';

	/** The n:attributes making a block or a define of their element or its content. */
	public const BLOCK_ATTRIBUTES = [
		self::N_ATTRIBUTE_PREFIX . 'block' => 'block',
		self::N_ATTRIBUTE_PREFIX . 'inner-block' => 'block',
		self::N_ATTRIBUTE_PREFIX . 'define' => 'define',
		self::N_ATTRIBUTE_PREFIX . 'inner-define' => 'define',
	];

	private function __construct()
	{
	}

	/**
	 * @param array<Token> $tokens
	 */
	public static function opensBody(array $tokens, int $index): bool
	{
		$token = $tokens[$index];

		return !$token->empty
			&& in_array($token->name, PairedTags::NAMES, true)
			&& !self::isGettextShorthand($token)
			&& !(in_array($token->name, self::AUTO_EMPTY_TAGS, true) && self::isAutoEmptySelfClosing(
				$tokens,
				$index,
				$token->name,
			));
	}

	/** Whether the token closes a body; a bare {/} closes the nearest open pair tag whatever its name. */
	public static function closesBody(Token $token): bool
	{
		return $token->name === '' || in_array($token->name, PairedTags::NAMES, true);
	}

	/**
	 * @param array<Token> $tokens
	 */
	private static function isAutoEmptySelfClosing(array $tokens, int $index, string $name): bool
	{
		$pos = $index;
		while (isset($tokens[++$pos])) {
			$next = $tokens[$pos];
			if (
				($next->type === Token::MACRO_TAG && $next->name === $name)
				|| ($next->type === Token::HTML_ATTRIBUTE_BEGIN && $next->name === self::N_ATTRIBUTE_PREFIX . $name)
			) {
				return !$next->closing;
			}
		}

		return true;
	}

	/**
	 * Whether the token is the {_ 'text'} shorthand CoreMacros::macroTranslate() self-closes; {_}...{/_} with no
	 * arguments stays a pair.
	 */
	private static function isGettextShorthand(Token $token): bool
	{
		return $token->name === '_' && trim($token->value) !== '';
	}

}
