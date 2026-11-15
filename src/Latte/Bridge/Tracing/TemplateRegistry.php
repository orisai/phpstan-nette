<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Forms\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

// What one template object has registered on one path: each filter, function and tag with whether every joined path
// registers it (and, when not, why a path lacks it), each variable assigned with the union of its assigned types, the
// registrations opening a set, and its file.
/**
 * @phpstan-type Registration array{always: bool, fact: CallableFact, reason: string|null}
 * @phpstan-type Assignment array{always: bool, type: Type, reason: string|null}
 * @phpstan-type Opening array{type: self::FILTER|self::FUNCTION|self::TAG|self::VARIABLE, reason: CallableFact::OPEN_*, method: string}
 */
final class TemplateRegistry
{

	public const FILTER = 'filter';

	public const FUNCTION = 'function';

	public const TAG = 'tag';

	public const VARIABLE = 'variable';

	public const FILE_OPAQUE = false;

	/** @var array<self::FILTER|self::FUNCTION|self::TAG, array<string, Registration>> */
	private array $callables;

	/** @var array<string, Assignment> */
	private array $variables;

	/** @var array<string, Opening> */
	private array $openings;

	/** @var string|false|null */
	private $file;

	/**
	 * @param array<self::FILTER|self::FUNCTION|self::TAG, array<string, Registration>> $callables
	 * @param array<string, Assignment> $variables
	 * @param array<string, Opening> $openings
	 * @param string|false|null $file
	 */
	private function __construct(array $callables, array $variables, array $openings, $file)
	{
		$this->callables = $callables;
		$this->variables = $variables;
		$this->openings = $openings;
		$this->file = $file;
	}

	public static function empty(): self
	{
		return new self([self::FILTER => [], self::FUNCTION => [], self::TAG => []], [], [], null);
	}

	/**
	 * @param self::FILTER|self::FUNCTION|self::TAG $type
	 * @return array<string, Registration>
	 */
	public function getCallables(string $type): array
	{
		return $this->callables[$type];
	}

	/**
	 * @return array<string, Assignment>
	 */
	public function getVariables(): array
	{
		return $this->variables;
	}

	/**
	 * @return array<string, Opening>
	 */
	public function getOpenings(): array
	{
		return $this->openings;
	}

	/**
	 * @return string|false|null
	 */
	public function getFile()
	{
		return $this->file;
	}

	/**
	 * @param self::FILTER|self::FUNCTION|self::TAG $type
	 */
	public function withCallable(string $type, string $name, CallableFact $fact): self
	{
		$callables = $this->callables;
		$callables[$type][$name] = ['always' => true, 'fact' => $fact, 'reason' => null];

		return new self($callables, $this->variables, $this->openings, $this->file);
	}

	/**
	 * @param self::FILTER|self::FUNCTION|self::TAG $type
	 * @param Registration $registration
	 */
	public function withRegistration(string $type, string $name, array $registration): self
	{
		$callables = $this->callables;
		$callables[$type][$name] = $registration;

		return new self($callables, $this->variables, $this->openings, $this->file);
	}

	// An assignment replaces what the path had: the variable is defined from here on, with the assigned type.
	public function withVariable(string $name, Type $type): self
	{
		$variables = $this->variables;
		$variables[$name] = ['always' => true, 'type' => $type, 'reason' => null];

		return new self($this->callables, $variables, $this->openings, $this->file);
	}

	/**
	 * @param Assignment $assignment
	 */
	public function withAssignment(string $name, array $assignment): self
	{
		$variables = $this->variables;
		$variables[$name] = $assignment;

		return new self($this->callables, $variables, $this->openings, $this->file);
	}

	/**
	 * @param self::FILTER|self::FUNCTION|self::TAG|self::VARIABLE $type
	 * @param CallableFact::OPEN_* $reason
	 */
	public function withOpening(string $type, string $reason, string $method): self
	{
		$key = $type . "\0" . $method . "\0" . $reason;
		if (isset($this->openings[$key])) {
			return $this;
		}

		$openings = $this->openings;
		$openings[$key] = ['type' => $type, 'reason' => $reason, 'method' => $method];

		return new self($this->callables, $this->variables, $openings, $this->file);
	}

	/**
	 * @param string|false $file
	 */
	public function withFile($file): self
	{
		return new self($this->callables, $this->variables, $this->openings, $file);
	}

	// A path without this template object at all joins as one that registered nothing on it.
	public function joinedWith(?self $other, string $reason): self
	{
		$other ??= self::empty();
		if ($other === $this) {
			return $this;
		}

		$callables = [];
		foreach ([self::FILTER, self::FUNCTION, self::TAG] as $type) {
			$callables[$type] = self::joinedCallables($this->callables[$type], $other->callables[$type], $reason);
		}

		return new self(
			$callables,
			self::joinedVariables($this->variables, $other->variables, $reason),
			$this->openings + $other->openings,
			$this->file === $other->file ? $this->file : self::FILE_OPAQUE,
		);
	}

	// Registered on a path where the other lacks it, or only maybe: maybe, keeping the first reason.

	/**
	 * @param Registration $registration
	 * @return Registration
	 */
	public static function lowered(array $registration, string $reason): array
	{
		if (!$registration['always']) {
			return $registration;
		}

		return [
			'always' => false,
			'fact' => self::withCertainty($registration['fact'], Certainty::MAYBE),
			'reason' => $reason,
		];
	}

	/**
	 * @param Assignment $assignment
	 * @return Assignment
	 */
	public static function loweredAssignment(array $assignment, string $reason): array
	{
		return $assignment['always']
			? ['always' => false, 'type' => $assignment['type'], 'reason' => $reason]
			: $assignment;
	}

	/**
	 * @param array<string, Registration> $left
	 * @param array<string, Registration> $right
	 * @return array<string, Registration>
	 */
	private static function joinedCallables(array $left, array $right, string $reason): array
	{
		$joined = [];
		foreach ($left as $name => $registration) {
			$other = $right[$name] ?? null;
			if ($other === null) {
				$joined[$name] = self::lowered($registration, $reason);

				continue;
			}

			$fact = $registration['fact']->mergedWith($other['fact']);
			if ($registration['always'] && $other['always']) {
				$joined[$name] = ['always' => true, 'fact' => $fact, 'reason' => null];

				continue;
			}

			$joined[$name] = [
				'always' => false,
				'fact' => $fact,
				'reason' => $registration['reason'] ?? $other['reason'] ?? $reason,
			];
		}

		foreach ($right as $name => $registration) {
			if (!isset($left[$name])) {
				$joined[$name] = self::lowered($registration, $reason);
			}
		}

		return $joined;
	}

	/**
	 * @param array<string, Assignment> $left
	 * @param array<string, Assignment> $right
	 * @return array<string, Assignment>
	 */
	private static function joinedVariables(array $left, array $right, string $reason): array
	{
		if ($left === $right) {
			return $left;
		}

		$joined = [];
		foreach ($left as $name => $assignment) {
			$other = $right[$name] ?? null;
			if ($other === null) {
				$joined[$name] = self::loweredAssignment($assignment, $reason);

				continue;
			}

			$type = $assignment['type'] === $other['type'] || $assignment['type']->equals($other['type'])
				? $assignment['type']
				: TypeCombinator::union($assignment['type'], $other['type']);
			$joined[$name] = $assignment['always'] && $other['always']
				? ['always' => true, 'type' => $type, 'reason' => null]
				: ['always' => false, 'type' => $type, 'reason' => $assignment['reason'] ?? $other['reason'] ?? $reason];
		}

		foreach ($right as $name => $assignment) {
			if (!isset($left[$name])) {
				$joined[$name] = self::loweredAssignment($assignment, $reason);
			}
		}

		return $joined;
	}

	/**
	 * @param Certainty::* $certainty
	 */
	private static function withCertainty(CallableFact $fact, string $certainty): CallableFact
	{
		return new CallableFact(
			$fact->getName(),
			$fact->getKind(),
			$fact->getTarget(),
			$fact->isContentAware(),
			$certainty,
			$fact->getSites(),
		);
	}

}
