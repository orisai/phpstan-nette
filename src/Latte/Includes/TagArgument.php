<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use function strlen;
use function strpbrk;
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

	/** @var self::LITERAL_*|null */
	private ?string $literalType;

	private ?string $keySource;

	private ?string $keyVariable;

	/**
	 * @param self::LITERAL_*|null $literalType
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
	 * @return self::LITERAL_*|null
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
