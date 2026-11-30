<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Shape\Certainty;
use PHPStan\Rules\IdentifierRuleError;

// What a read of a form child by name gets in the analysis: the findings reported at it, or the instances whose adds
// decide it at the end of the run. A certain verdict is a read that throws on every path, which the read's type carries
// as PHPStan's error type (FormAccessExpressionTypeResolver), so PHPStan adds nothing on what follows it.
final class FormReadVerdict
{

	/** @var list<IdentifierRuleError> */
	private array $errors;

	private bool $certain;

	/** @var array{non-empty-list<array{string, string, non-empty-list<string>, bool}>, string, bool, Certainty::*}|null */
	private ?array $pending;

	/**
	 * @param list<IdentifierRuleError> $errors
	 * @param array{non-empty-list<array{string, string, non-empty-list<string>, bool}>, string, bool, Certainty::*}|null $pending
	 */
	private function __construct(array $errors, bool $certain, ?array $pending)
	{
		$this->errors = $errors;
		$this->certain = $certain;
		$this->pending = $pending;
	}

	public static function none(): self
	{
		return new self([], false, null);
	}

	public static function possible(IdentifierRuleError $error): self
	{
		return new self([$error], false, null);
	}

	public static function certain(IdentifierRuleError $error): self
	{
		return new self([$error], true, null);
	}

	/**
	 * @param non-empty-list<array{string, string, non-empty-list<string>, bool}> $instances
	 * @param Certainty::* $closed
	 */
	public static function pending(array $instances, string $name, bool $caught, string $closed): self
	{
		return new self([], false, [$instances, $name, $caught, $closed]);
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function getErrors(): array
	{
		return $this->errors;
	}

	public function isCertain(): bool
	{
		return $this->certain;
	}

	/**
	 * @return array{non-empty-list<array{string, string, non-empty-list<string>, bool}>, string, bool, Certainty::*}|null
	 */
	public function getPending(): ?array
	{
		return $this->pending;
	}

}
