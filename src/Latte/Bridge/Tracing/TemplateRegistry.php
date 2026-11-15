<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Forms\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;

// What one template object has registered on one path: each filter and function with whether every joined path
// registers it (and, when not, why a path lacks it), the registrations opening either set, and its file.
/**
 * @phpstan-type Registration array{always: bool, fact: CallableFact, reason: string|null}
 * @phpstan-type Opening array{type: self::FILTER|self::FUNCTION, reason: CallableFact::OPEN_*, method: string}
 */
final class TemplateRegistry
{

	public const FILTER = 'filter';

	public const FUNCTION = 'function';

	public const FILE_OPAQUE = false;

	/** @var array<self::FILTER|self::FUNCTION, array<string, Registration>> */
	private array $callables;

	/** @var array<string, Opening> */
	private array $openings;

	/** @var string|false|null */
	private $file;

	/**
	 * @param array<self::FILTER|self::FUNCTION, array<string, Registration>> $callables
	 * @param array<string, Opening> $openings
	 * @param string|false|null $file
	 */
	private function __construct(array $callables, array $openings, $file)
	{
		$this->callables = $callables;
		$this->openings = $openings;
		$this->file = $file;
	}

	public static function empty(): self
	{
		return new self([self::FILTER => [], self::FUNCTION => []], [], null);
	}

	/**
	 * @param self::FILTER|self::FUNCTION $type
	 * @return array<string, Registration>
	 */
	public function getCallables(string $type): array
	{
		return $this->callables[$type];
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
	 * @param self::FILTER|self::FUNCTION $type
	 */
	public function withCallable(string $type, string $name, CallableFact $fact): self
	{
		$callables = $this->callables;
		$callables[$type][$name] = ['always' => true, 'fact' => $fact, 'reason' => null];

		return new self($callables, $this->openings, $this->file);
	}

	/**
	 * @param self::FILTER|self::FUNCTION $type
	 * @param Registration $registration
	 */
	public function withRegistration(string $type, string $name, array $registration): self
	{
		$callables = $this->callables;
		$callables[$type][$name] = $registration;

		return new self($callables, $this->openings, $this->file);
	}

	/**
	 * @param self::FILTER|self::FUNCTION $type
	 * @param CallableFact::OPEN_* $reason
	 */
	public function withOpening(string $type, string $reason, string $method): self
	{
		$openings = $this->openings;
		$openings[$type . "\0" . $method . "\0" . $reason] = ['type' => $type, 'reason' => $reason, 'method' => $method];

		return new self($this->callables, $openings, $this->file);
	}

	/**
	 * @param string|false $file
	 */
	public function withFile($file): self
	{
		return new self($this->callables, $this->openings, $file);
	}

	// A path without this template object at all joins as one that registered nothing on it.
	public function joinedWith(?self $other, string $reason): self
	{
		$other ??= self::empty();
		$callables = [];
		foreach ([self::FILTER, self::FUNCTION] as $type) {
			$callables[$type] = self::joinedCallables($this->callables[$type], $other->callables[$type], $reason);
		}

		return new self(
			$callables,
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
