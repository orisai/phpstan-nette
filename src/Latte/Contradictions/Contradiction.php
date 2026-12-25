<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Contradictions;

use PHPStan\Type\Type;

/**
 * A declaration of a template variable that does not accept a value a render gives to the variable.
 *
 * @phpstan-import-type Value from RenderedValues
 */
final class Contradiction
{

	private string $subject;

	private Type $declared;

	private int $line;

	private bool $certain;

	/** @var non-empty-list<Value> */
	private array $refused;

	/** @var list<Value> */
	private array $fitting;

	/**
	 * @param string $subject the variable or the property of a template class, in words
	 * @param bool $certain whether no value the variable may get is known to fit or not known
	 * @param non-empty-list<Value> $refused
	 * @param list<Value> $fitting
	 */
	public function __construct(
		string $subject,
		Type $declared,
		int $line,
		bool $certain,
		array $refused,
		array $fitting
	)
	{
		$this->subject = $subject;
		$this->declared = $declared;
		$this->line = $line;
		$this->certain = $certain;
		$this->refused = $refused;
		$this->fitting = $fitting;
	}

	public function getSubject(): string
	{
		return $this->subject;
	}

	public function getDeclared(): Type
	{
		return $this->declared;
	}

	public function getLine(): int
	{
		return $this->line;
	}

	public function isCertain(): bool
	{
		return $this->certain;
	}

	/**
	 * @return non-empty-list<Value>
	 */
	public function getRefused(): array
	{
		return $this->refused;
	}

	/**
	 * @return list<Value>
	 */
	public function getFitting(): array
	{
		return $this->fitting;
	}

}
