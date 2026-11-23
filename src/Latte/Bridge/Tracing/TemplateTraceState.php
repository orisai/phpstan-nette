<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeHolder;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Nette\Tracing\Compose\DomainState;
use OriPhpstan\Nette\Tracing\Compose\PartitionedState;
use OriPhpstan\Nette\Tracing\Compose\ValueId;
use function assert;
use function ksort;
use function serialize;
use const SORT_STRING;

// The Latte domain on one path: the registries of the template objects it holds - the renderer's own template
// ('own'), the one a createTemplate() override builds ('created'), templates held in locals or created in place -,
// what the path registered on any of them ('anywhere') and the renders observed so far.
final class TemplateTraceState implements PartitionedState, ComponentTreeHolder
{

	public const OWN = 'own';

	public const CREATED = 'created';

	public const ANYWHERE = '*';

	/** @var array<string, TemplateRegistry> */
	private array $registries;

	private TemplateRegistry $creation;

	/** @var array<int, TemplateObservation> */
	private array $observations;

	/** @var array<string, bool> */
	private array $sites;

	private ComponentTreeState $tree;

	/**
	 * @param array<string, TemplateRegistry> $registries
	 * @param array<int, TemplateObservation> $observations
	 * @param array<string, bool> $sites
	 */
	public function __construct(
		array $registries,
		TemplateRegistry $creation,
		array $observations = [],
		array $sites = [],
		?ComponentTreeState $tree = null
	)
	{
		$this->registries = $registries;
		$this->creation = $creation;
		$this->observations = $observations;
		$this->sites = $sites;
		$this->tree = $tree ?? ComponentTreeState::empty()->withParent(ValueId::ENTRY, ComponentTreeState::LATER);
	}

	public function getComponentTree(): ComponentTreeState
	{
		return $this->tree;
	}

	public function withComponentTree(ComponentTreeState $tree): self
	{
		return new self($this->registries, $this->creation, $this->observations, $this->sites, $tree);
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

	/**
	 * @return array<string, TemplateRegistry>
	 */
	public function getRegistries(): array
	{
		return $this->registries;
	}

	public function withRegistry(string $identity, TemplateRegistry $registry): self
	{
		$registries = $this->registries;
		$registries[$identity] = $registry;

		return new self($registries, $this->creation, $this->observations, $this->sites, $this->tree);
	}

	public function withObservation(TemplateObservation $observation): self
	{
		$observations = $this->observations;
		$observations[$observation->getId()] = $observation;

		return new self($this->registries, $this->creation, $observations, $this->sites, $this->tree);
	}

	// A lifecycle site (LatteTraceHooks::getSites()) the path ran.
	public function withSite(string $key): self
	{
		if ($this->sites[$key] ?? false) {
			return $this;
		}

		$sites = $this->sites;
		$sites[$key] = true;

		return new self($this->registries, $this->creation, $this->observations, $sites, $this->tree);
	}

	// The lifecycle sites the path ran, true where every path joined into it did.

	/**
	 * @return array<string, bool>
	 */
	public function getSites(): array
	{
		return $this->sites;
	}

	/**
	 * @return array<int, TemplateObservation>
	 */
	public function getObservations(): array
	{
		return $this->observations;
	}

	// The renderer's own template and what the path registered anywhere exist on every path; a template object a path
	// creates does not exist on a path joining it that never created it, which therefore takes nothing from it.
	private static function isRenderers(string $identity): bool
	{
		return $identity === self::OWN || $identity === self::ANYWHERE || $identity === self::CREATED;
	}

	// The files the template objects other than the renderer's own hold (its own is a path variable): paths holding
	// different ones stay apart, so each file renders with what the path setting it assigned.
	public function partition(): string
	{
		$files = [];
		foreach ($this->registries as $identity => $registry) {
			if ($identity === self::OWN || $identity === self::ANYWHERE || $registry->getFile() === null) {
				continue;
			}

			$files[$identity] = $registry->getFile();
		}

		if ($files === []) {
			return '';
		}

		ksort($files, SORT_STRING);

		return serialize($files);
	}

	public function joinedApart(DomainState $other, string $reason): DomainState
	{
		return $this->joined($other, $reason, true);
	}

	public function joinedWith(DomainState $other, string $reason): DomainState
	{
		return $this->joined($other, $reason, false);
	}

	private function joined(DomainState $other, string $reason, bool $apart): self
	{
		assert($other instanceof self);
		// Paths joining where no construct of the code decides between them (entering a lifecycle hook) differ by
		// conditions earlier on them.
		$reason = $reason === '' ? 'conditionally' : $reason;
		$registries = [];
		foreach ($this->registries as $identity => $registry) {
			$registries[$identity] = isset($other->registries[$identity]) || self::isRenderers($identity)
				? $registry->joinedWith($other->registries[$identity] ?? null, $reason, $apart)
				: $registry;
		}

		foreach ($other->registries as $identity => $registry) {
			if (!isset($this->registries[$identity])) {
				$registries[$identity] = self::isRenderers($identity)
					? $registry->joinedWith(null, $reason, $apart)
					: $registry;
			}
		}

		$sites = [];
		foreach ($this->sites + $other->sites as $key => $_) {
			$sites[$key] = ($this->sites[$key] ?? false) && ($other->sites[$key] ?? false);
		}

		$tree = $this->tree->joinedWith($other->tree, $reason);
		assert($tree instanceof ComponentTreeState);

		return new self($registries, $this->creation, $this->observations + $other->observations, $sites, $tree);
	}

}
