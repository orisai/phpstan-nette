<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use PhpParser\Node\Expr;
use PhpParser\Node\Scalar\String_;
use PHPStan\Node\Printer\ExprPrinter;

/**
 * The expression a scope keeps for a passed read. It is made of what the read is, so the scope forgets it with its
 * receiver or a variable of its name.
 */
final class PassedRead extends Expr
{

	public Expr $receiver;

	public Expr $name;

	/**
	 * @param string $mark tells the kinds of passed reads of one component apart
	 * @param string $receiverKey the receiver as PHPStan prints it
	 * @param string $nameKey the name as PHPStan prints it, or a literal one itself
	 */
	public function __construct(Expr $receiver, Expr $name, string $mark, string $receiverKey, string $nameKey)
	{
		// PHPStan keys an expression by its printed form, which it caches here; its printer does not know this one.
		parent::__construct([ExprPrinter::ATTRIBUTE_CACHE_KEY => self::key($mark, $receiverKey, $name, $nameKey)]);
		$this->receiver = $receiver;
		$this->name = $name;
	}

	private static function key(string $mark, string $receiverKey, Expr $name, string $nameKey): string
	{
		return $mark . '(' . $receiverKey . ($name instanceof String_ ? '=' : '~') . $nameKey . ')';
	}

	public function getType(): string
	{
		return 'Orisai_PassedRead';
	}

	/**
	 * @return list<string>
	 */
	public function getSubNodeNames(): array
	{
		return ['receiver', 'name'];
	}

}
