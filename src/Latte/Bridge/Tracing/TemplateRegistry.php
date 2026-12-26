<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\RenderContextFact;
use OriPhpstan\Nette\Support\HandedUnion;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_values;
use function ksort;
use function serialize;
use const SORT_STRING;

/**
 * What the paths register on one template object: each filter, function and tag with whether every path registers it
 * (when not, why), each variable with the union of its assigned types, the registrations opening a set, and its file.
 *
 * @phpstan-type Registration array{always: bool, fact: CallableFact, reason: string|null}
 * @phpstan-type Write array{how: string, in: string, file: string, type: Type}
 * @phpstan-type Assignment array{always: bool, type: Type, reason: string|null, writes: array<string, Write>}
 * @phpstan-type Opening array{type: self::FILTER|self::FUNCTION|self::TAG|self::VARIABLE, reason: CallableFact::OPEN_*, method: string}
 * @phpstan-type Creation array{kind: RenderContextFact::CREATED_*, class: string|null, control: PhpRenderFacts::CONTROL_*|null, file: string, line: int}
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

	/** @var array<string, Creation> */
	private array $creations;

	private ?string $fileSite;

	/**
	 * @param array<self::FILTER|self::FUNCTION|self::TAG, array<string, Registration>> $callables
	 * @param array<string, Assignment> $variables
	 * @param array<string, Opening> $openings
	 * @param string|false|null $file
	 * @param array<string, Creation> $creations
	 */
	private function __construct(
		array $callables,
		array $variables,
		array $openings,
		$file,
		array $creations = [],
		?string $fileSite = null
	)
	{
		$this->callables = $callables;
		$this->variables = $variables;
		$this->openings = $openings;
		$this->file = $file;
		$this->creations = $creations;
		$this->fileSite = $fileSite;
	}

	public static function empty(): self
	{
		return new self([self::FILTER => [], self::FUNCTION => [], self::TAG => []], [], [], null);
	}

	/**
	 * @return list<Creation> where the template object was created and of which class, one per creation the paths
	 *   joined here took; none for the renderer's own template and an object the trace did not see created
	 */
	public function getCreations(): array
	{
		$creations = $this->creations;
		ksort($creations, SORT_STRING);

		return array_values($creations);
	}

	/**
	 * @param Creation $creation
	 */
	public function withCreation(array $creation): self
	{
		return new self(
			$this->callables,
			$this->variables,
			$this->openings,
			$this->file,
			[serialize($creation) => $creation],
			$this->fileSite,
		);
	}

	/**
	 * The registry with where the replacing template object was created and its file.
	 */
	public function withObjectOf(self $other): self
	{
		return new self(
			$this->callables,
			$this->variables,
			$this->openings,
			$other->file,
			$other->creations === [] ? $this->creations : $other->creations,
			$other->fileSite,
		);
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

		return new self($callables, $this->variables, $this->openings, $this->file, $this->creations, $this->fileSite);
	}

	/**
	 * @param self::FILTER|self::FUNCTION|self::TAG $type
	 * @param Registration $registration
	 */
	public function withRegistration(string $type, string $name, array $registration): self
	{
		$callables = $this->callables;
		$callables[$type][$name] = $registration;

		return new self($callables, $this->variables, $this->openings, $this->file, $this->creations, $this->fileSite);
	}

	/**
	 * An assignment replaces what the path had: the variable is defined from here on, with the assigned type.
	 *
	 * @param array<string, Write> $writes
	 */
	public function withVariable(string $name, Type $type, array $writes = []): self
	{
		$variables = $this->variables;
		$variables[$name] = ['always' => true, 'type' => $type, 'reason' => null, 'writes' => $writes];

		return new self($this->callables, $variables, $this->openings, $this->file, $this->creations, $this->fileSite);
	}

	/**
	 * @param Assignment $assignment
	 */
	public function withAssignment(string $name, array $assignment): self
	{
		$variables = $this->variables;
		$variables[$name] = $assignment;

		return new self($this->callables, $variables, $this->openings, $this->file, $this->creations, $this->fileSite);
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

		return new self($this->callables, $this->variables, $openings, $this->file, $this->creations, $this->fileSite);
	}

	/**
	 * @return string|null the setFile() site that set the file last, null where none did
	 */
	public function getFileSite(): ?string
	{
		return $this->fileSite;
	}

	/**
	 * @param string|false $file
	 */
	public function withFile($file, ?string $site = null): self
	{
		return new self($this->callables, $this->variables, $this->openings, $file, $this->creations, $site);
	}

	/**
	 * The registries of two joined paths; a path without the template object registered nothing on it. Different files
	 * join as the alternatives of both, or, joining paths kept apart by their files, as an unknown one.
	 */
	public function joinedWith(?self $other, string $reason, bool $apart = false): self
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
			$this->file === $other->file
				? $this->file
				: ($apart ? self::FILE_OPAQUE : TemplateFiles::either($this->file, $other->file)),
			$this->creations + $other->creations,
			$this->fileSite === $other->fileSite ? $this->fileSite : null,
		);
	}

	/**
	 * What either registry has: always where one of them always has it.
	 */
	public function orWith(self $other): self
	{
		$left = $this;
		foreach ([self::FILTER, self::FUNCTION, self::TAG] as $type) {
			$own = $left->getCallables($type);
			foreach ($other->getCallables($type) as $name => $registration) {
				$existing = $own[$name] ?? null;
				$left = $left->withRegistration($type, $name, $existing === null ? $registration : [
					'always' => $existing['always'] || $registration['always'],
					'fact' => $existing['fact']->mergedWith($registration['fact']),
					'reason' => $existing['always'] || $registration['always']
						? null
						: $existing['reason'] ?? $registration['reason'],
				]);
			}
		}

		$own = $left->getVariables();
		foreach ($other->getVariables() as $name => $assignment) {
			$existing = $own[$name] ?? null;
			$left = $left->withAssignment($name, $existing === null ? $assignment : [
				'always' => $existing['always'] || $assignment['always'],
				'type' => TypeCombinator::union($existing['type'], $assignment['type']),
				'reason' => $existing['always'] || $assignment['always']
					? null
					: $existing['reason'] ?? $assignment['reason'],
				'writes' => self::joinedWrites($existing['writes'], $assignment['writes']),
			]);
		}

		foreach ($other->getOpenings() as $opening) {
			$left = $left->withOpening($opening['type'], $opening['reason'], $opening['method']);
		}

		return $left;
	}

	/**
	 * Everything registered, only maybe: what a replaced template object held.
	 */
	public function loweredAll(string $reason): self
	{
		$callables = [];
		foreach ($this->callables as $type => $registrations) {
			$callables[$type] = [];
			foreach ($registrations as $name => $registration) {
				$callables[$type][$name] = self::lowered($registration, $reason);
			}
		}

		$variables = [];
		foreach ($this->variables as $name => $assignment) {
			$variables[$name] = self::loweredAssignment($assignment, $reason);
		}

		return new self($callables, $variables, $this->openings, $this->file, $this->creations, $this->fileSite);
	}

	/**
	 * A registration on a path where the other lacks it, or only maybe: maybe, keeping the first reason.
	 *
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
			? ['always' => false, 'type' => $assignment['type'], 'reason' => $reason, 'writes' => $assignment['writes']]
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

			if ($registration === $other) {
				$joined[$name] = $registration;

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
			$always = $assignment['always'] && $other['always'];
			$joined[$name] = [
				'always' => $always,
				'type' => $type,
				'reason' => $always ? null : $assignment['reason'] ?? $other['reason'] ?? $reason,
				'writes' => self::joinedWrites($assignment['writes'], $other['writes']),
			];
		}

		foreach ($right as $name => $assignment) {
			if (!isset($left[$name])) {
				$joined[$name] = self::loweredAssignment($assignment, $reason);
			}
		}

		return $joined;
	}

	/**
	 * @param array<string, Write> $left
	 * @param array<string, Write> $right
	 * @return array<string, Write>
	 */
	public static function joinedWrites(array $left, array $right): array
	{
		foreach ($left === $right ? [] : $right as $key => $write) {
			if (!isset($left[$key])) {
				$left[$key] = $write;
			} elseif ($left[$key]['type'] !== $write['type'] && !$left[$key]['type']->equals($write['type'])) {
				$left[$key]['type'] = HandedUnion::of([$left[$key]['type'], $write['type']]);
			}
		}

		return $left;
	}

	/**
	 * @param Certainty::* $certainty
	 */
	private static function withCertainty(CallableFact $fact, string $certainty): CallableFact
	{
		return $fact->withCertainty($certainty);
	}

}
