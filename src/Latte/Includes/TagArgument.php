<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use function preg_match;
use function strlen;
use function strpbrk;
use function strpos;
use function strtolower;
use function strtr;
use function substr;

/**
 * One argument of an include-family tag as the installed Latte tokenizes it: a named pair, a spread, an item
 * keyed by an expression or a positional expression, with a lone variable or literal classified.
 */
final class TagArgument
{

	public const LITERAL_INT = 'int';

	public const LITERAL_FLOAT = 'float';

	public const LITERAL_STRING = 'string';

	public const LITERAL_BOOL = 'bool';

	public const LITERAL_NULL = 'null';

	private ?string $name;

	private string $source;

	private bool $spread;

	private ?string $variable;

	private ?string $literalType;

	private ?string $keySource;

	private ?string $keyVariable;

	/**
	 * @param string|null $literalType the type of a lone literal, as `literalType()` gives it
	 */
	public function __construct(
		?string $name,
		string $source,
		bool $spread,
		?string $variable = null,
		?string $literalType = null,
		?string $keySource = null,
		?string $keyVariable = null
	)
	{
		$this->name = $name;
		$this->source = $source;
		$this->spread = $spread;
		$this->variable = $variable;
		$this->literalType = $literalType;
		$this->keySource = $keySource;
		$this->keyVariable = $keyVariable;
	}

	/**
	 * The type of a literal token: its value where a PHPDoc type spells it, else its kind.
	 *
	 * @param self::LITERAL_* $kind
	 */
	public static function literalType(string $kind, string $text): string
	{
		switch ($kind) {
			case self::LITERAL_INT:
				return preg_match('~^-?(?:0|[1-9][0-9]{0,17})$~D', $text) === 1 ? $text : self::LITERAL_INT;
			case self::LITERAL_STRING:
				$value = self::constantKey($text);

				return $value !== null ? self::stringType($value) : self::LITERAL_STRING;
			case self::LITERAL_BOOL:
				return strtolower($text);
			default:
				return $kind;
		}
	}

	/**
	 * @return string the constant string type of the value, `string` for one a PHPDoc type does not spell
	 */
	public static function stringType(string $value): string
	{
		return strpbrk($value, "'\\\r\n") === false && strpos($value, '*/') === false ? "'" . $value . "'" : 'string';
	}

	/**
	 * @return string|null the value of a constant string key as PHP reads it, null for an interpolating or escaping
	 *   double-quoted one
	 */
	public static function constantKey(string $literal): ?string
	{
		$quote = $literal[0] ?? '';
		if (strlen($literal) < 2 || substr($literal, -1) !== $quote) {
			return null; // @codeCoverageIgnore the lexers pass a constant string token, quoted at both ends
		}

		$inner = substr($literal, 1, -1);
		if ($quote === "'") {
			return strtr($inner, ['\\\\' => '\\', "\\'" => "'"]);
		}

		return $quote === '"' && strpbrk($inner, '$\\') === false ? $inner : null;
	}

	public function getName(): ?string
	{
		return $this->name;
	}

	public function getSource(): string
	{
		return $this->source;
	}

	public function isSpread(): bool
	{
		return $this->spread;
	}

	public function getVariable(): ?string
	{
		return $this->variable;
	}

	/**
	 * @return string|null the type of a lone literal: its value where a PHPDoc type spells it, else its kind
	 */
	public function getLiteralType(): ?string
	{
		return $this->literalType;
	}

	/**
	 * @return string|null the key expression of an item keyed by an expression, null for every other argument
	 */
	public function getKeySource(): ?string
	{
		return $this->keySource;
	}

	public function isDynamicKey(): bool
	{
		return $this->keySource !== null;
	}

	public function getKeyVariable(): ?string
	{
		return $this->keyVariable;
	}

}
