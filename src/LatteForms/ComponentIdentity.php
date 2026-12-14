<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

/**
 * What a named component is, for the type-aware macro checks: the kind of the Forms shape channel it is recorded in
 * (a replicator is a container) and that channel's class evidence.
 */
final class ComponentIdentity
{

	public const KIND_CONTAINER = 'container';

	public const KIND_CONTROL = 'control';

	/** @var self::KIND_* */
	private string $kind;

	/** @var list<string>|null */
	private ?array $classes;

	private ?string $similarOwnChild;

	/**
	 * @param self::KIND_* $kind
	 * @param list<string>|null $classes
	 */
	public function __construct(string $kind, ?array $classes, ?string $similarOwnChild = null)
	{
		$this->kind = $kind;
		$this->classes = $classes;
		$this->similarOwnChild = $similarOwnChild;
	}

	/**
	 * @return self::KIND_*
	 */
	public function getKind(): string
	{
		return $this->kind;
	}

	/**
	 * @return list<string>|null null when the channel carries no class evidence
	 */
	public function getClasses(): ?array
	{
		return $this->classes;
	}

	/** For a row named by a literal segment, the replicator's own child of a similar name. */
	public function getSimilarOwnChild(): ?string
	{
		return $this->similarOwnChild;
	}

}
