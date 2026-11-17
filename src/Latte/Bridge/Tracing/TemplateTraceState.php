<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Tracing\Compose\DomainState;
use function assert;

// The Latte domain on one path: the registries of the template objects it holds - the renderer's own template
// ('own'), the one a createTemplate() override builds ('created'), templates held in locals or created in place -,
// what the path registered on any of them ('anywhere') and the renders observed so far.
final class TemplateTraceState implements DomainState
{

	public const OWN = 'own';

	public const CREATED = 'created';

	public const ANYWHERE = '*';

	/** @var array<string, TemplateRegistry> */
	private array $registries;

	private TemplateRegistry $creation;

	/** @var array<int, TemplateObservation> */
	private array $observations;

	/**
	 * @param array<string, TemplateRegistry> $registries
	 * @param array<int, TemplateObservation> $observations
	 */
	public function __construct(array $registries, TemplateRegistry $creation, array $observations = [])
	{
		$this->registries = $registries;
		$this->creation = $creation;
		$this->observations = $observations;
	}

	// What every template createTemplate() returns starts with: the registrations of the override.
	public function getCreation(): TemplateRegistry
	{
		return $this->creation;
	}

	public function registry(string $identity): TemplateRegistry
	{
		return $this->registries[$identity]
			?? ($identity === self::OWN || $identity === self::ANYWHERE ? $this->creation : TemplateRegistry::empty());
	}

	public function withRegistry(string $identity, TemplateRegistry $registry): self
	{
		$registries = $this->registries;
		$registries[$identity] = $registry;

		return new self($registries, $this->creation, $this->observations);
	}

	public function withObservation(TemplateObservation $observation): self
	{
		$observations = $this->observations;
		$observations[$observation->getId()] = $observation;

		return new self($this->registries, $this->creation, $observations);
	}

	/**
	 * @return array<int, TemplateObservation>
	 */
	public function getObservations(): array
	{
		return $this->observations;
	}

	public function joinedWith(DomainState $other, string $reason): DomainState
	{
		assert($other instanceof self);
		$registries = [];
		foreach ($this->registries as $identity => $registry) {
			$registries[$identity] = $registry->joinedWith($other->registries[$identity] ?? null, $reason);
		}

		foreach ($other->registries as $identity => $registry) {
			if (!isset($this->registries[$identity])) {
				$registries[$identity] = $registry->joinedWith(null, $reason);
			}
		}

		return new self($registries, $this->creation, $this->observations + $other->observations);
	}

}
