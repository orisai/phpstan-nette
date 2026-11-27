<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Shape\Certainty;

final class ChildAnswer
{

	/** @var list<string> */
	private array $classes;

	/** @var Certainty::* */
	private string $presence;

	/** @var list<string> */
	private array $openReasons;

	/** @var list<string> */
	private array $readFiles;

	/** @var Certainty::*|null */
	private ?string $presenceIfClosed;

	/** @var list<string> */
	private array $instanceClasses;

	private bool $created;

	/**
	 * @param list<string> $classes
	 * @param Certainty::* $presence
	 * @param list<string> $openReasons
	 * @param list<string> $readFiles
	 * @param Certainty::*|null $presenceIfClosed
	 * @param list<string> $instanceClasses
	 */
	public function __construct(
		array $classes,
		string $presence,
		array $openReasons,
		array $readFiles = [],
		?string $presenceIfClosed = null,
		array $instanceClasses = [],
		bool $created = false
	)
	{
		$this->classes = $classes;
		$this->presence = $presence;
		$this->openReasons = $openReasons;
		$this->readFiles = $readFiles;
		$this->presenceIfClosed = $presenceIfClosed;
		$this->instanceClasses = $instanceClasses;
		$this->created = $created;
	}

	// The classes the child may be; empty when the trace knows none.

	/**
	 * @param array{list<string>, Certainty::*, list<string>, list<string>, Certainty::*|null, list<string>, bool} $data
	 */
	public static function fromArray(array $data): self
	{
		return new self($data[0], $data[1], $data[2], $data[3], $data[4], $data[5], $data[6]);
	}

	/**
	 * @return list<string>
	 */
	public function getClasses(): array
	{
		return $this->classes;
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
	public function getOpenReasons(): array
	{
		return $this->openReasons;
	}

	// The first-party files the answer was read from: an edit of one may change it.

	/**
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		return $this->readFiles;
	}

	// The presence were the only children the trace does not name those the class's own map may get after its
	// constructor (a later method, a subclass, outside code), which ComponentAdds answers; for a path of several names,
	// those the child holding the last name may get after the read created it (getInstanceClasses()); null where the
	// map is open for another reason too.

	/**
	 * @return Certainty::*|null
	 */
	public function getPresenceIfClosed(): ?string
	{
		return $this->presenceIfClosed;
	}

	// For a path of several names whose presence is pending, the classes of the child at the path before the last name:
	// an object the trace created or an unreadable call returned, whose later adds decide (rulings of 2026-11-26).

	/**
	 * @return list<string>
	 */
	public function getInstanceClasses(): array
	{
		return $this->instanceClasses;
	}

	// Whether every object the child may be is one the trace created with `new`, so that its classes are exact: no
	// subclass's factory reaches it.
	public function isCreated(): bool
	{
		return $this->created;
	}

	/**
	 * @return array{list<string>, Certainty::*, list<string>, list<string>, Certainty::*|null, list<string>, bool}
	 */
	public function toArray(): array
	{
		return [
			$this->classes,
			$this->presence,
			$this->openReasons,
			$this->readFiles,
			$this->presenceIfClosed,
			$this->instanceClasses,
			$this->created,
		];
	}

}
