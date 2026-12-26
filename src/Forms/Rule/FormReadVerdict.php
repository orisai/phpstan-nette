<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Tree\ExistenceVerdict;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use function strncmp;

/**
 * What a read of a form child by name gets: the findings reported at it, or the instances whose adds decide it at the
 * end of the run; a certain verdict is a read that throws on every path, typed as PHPStan's error type.
 */
final class FormReadVerdict
{

	/** @var list<IdentifierRuleError> */
	private array $errors;

	private bool $certain;

	/** @var array{non-empty-list<array{string, string, non-empty-list<string>, bool}>, string, bool, Certainty::*, array{string, string, bool}|null, string|null}|null */
	private ?array $pending;

	/**
	 * @param list<IdentifierRuleError> $errors
	 * @param array{non-empty-list<array{string, string, non-empty-list<string>, bool}>, string, bool, Certainty::*, array{string, string, bool}|null, string|null}|null $pending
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
		return new self([], false, [$instances, $name, $caught, $closed, null, null]);
	}

	/**
	 * The verdict on a read an override of offsetGet() keeps from being checked, or its question for the end of the run.
	 *
	 * @param array{string, bool} $override as of ExistenceVerdict::overridden()
	 */
	public function readThrough(array $override, string $name, string $owner): self
	{
		if ($this->pending === null) {
			return self::possible(ExistenceVerdict::overridden($name, $owner, $override));
		}

		$pending = $this->pending;
		$pending[4] = [$owner, $override[0], $override[1]];

		return new self([], false, $pending);
	}

	/**
	 * The verdict on a read of a form a subclass's override of offsetGet() may give: the child it lacks may exist.
	 */
	public function openedBy(string $subclassReason, string $name, int $line): self
	{
		if ($this->pending !== null) {
			$pending = $this->pending;
			$pending[5] = $subclassReason;

			return new self([], false, $pending);
		}

		return self::possible(
			RuleErrorBuilder::message("Form component '" . $name . "' may not exist.")
				->identifier('orisai.nette.component.possiblyNoSuchComponent')
				->tip(
					'The form may be another one: ' . $subclassReason
					. '. Check it with isset() or getComponent($name, false) first.',
				)
				->line($line)
				->build(),
		);
	}

	/** Whether nothing is known against the read. */
	public function isNone(): bool
	{
		return $this->errors === [] && $this->pending === null;
	}

	/** Whether the verdict is that the child may be missing. */
	public function isPossiblyMissing(): bool
	{
		foreach ($this->errors as $error) {
			if ($error->getIdentifier() !== 'orisai.nette.component.possiblyNoSuchComponent') {
				return false;
			}
		}

		return $this->errors !== [];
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

	/** Whether the verdict is that the child is or may be missing, rather than of another defect of the read. */
	public function isOfExistence(): bool
	{
		foreach ($this->errors as $error) {
			if (strncmp($error->getIdentifier(), 'orisai.nette.component.', 23) === 0) {
				return true;
			}
		}

		return $this->pending !== null;
	}

	/**
	 * @return array{non-empty-list<array{string, string, non-empty-list<string>, bool}>, string, bool, Certainty::*, array{string, string, bool}|null, string|null}|null
	 */
	public function getPending(): ?array
	{
		return $this->pending;
	}

}
