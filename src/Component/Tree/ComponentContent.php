<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Shape\Certainty;

/**
 * A component a factory gives, or one inside it, as an object of exactly the class declaring the factory holds it.
 *
 * @phpstan-type Data array{string, Certainty::*, list<string>, bool}
 */
final class ComponentContent
{

	private string $path;

	/** @var Certainty::* */
	private string $presence;

	/** @var list<string> */
	private array $classes;

	private bool $closed;

	/**
	 * @param string $path from the owner of the factory (`form-name`)
	 * @param Certainty::* $presence
	 * @param list<string> $classes empty where one of them is not known
	 * @param bool $closed whether every child of it is known
	 */
	public function __construct(string $path, string $presence, array $classes, bool $closed)
	{
		$this->path = $path;
		$this->presence = $presence;
		$this->classes = $classes;
		$this->closed = $closed;
	}

	public function getPath(): string
	{
		return $this->path;
	}

	/**
	 * @return Certainty::*
	 */
	public function getPresence(): string
	{
		return $this->presence;
	}

	/**
	 * @return list<string>
	 */
	public function getClasses(): array
	{
		return $this->classes;
	}

	public function isClosed(): bool
	{
		return $this->closed;
	}

	/**
	 * @return Data
	 */
	public function toArray(): array
	{
		return [$this->path, $this->presence, $this->classes, $this->closed];
	}

}
