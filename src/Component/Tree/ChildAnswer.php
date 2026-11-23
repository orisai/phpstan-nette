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

	/**
	 * @param list<string> $classes
	 * @param Certainty::* $presence
	 * @param list<string> $openReasons
	 * @param list<string> $readFiles
	 * @param Certainty::*|null $presenceIfClosed
	 */
	public function __construct(
		array $classes,
		string $presence,
		array $openReasons,
		array $readFiles = [],
		?string $presenceIfClosed = null
	)
	{
		$this->classes = $classes;
		$this->presence = $presence;
		$this->openReasons = $openReasons;
		$this->readFiles = $readFiles;
		$this->presenceIfClosed = $presenceIfClosed;
	}

	// The classes the child may be; empty when the trace knows none.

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
	// constructor (a later method, a subclass, outside code), which ComponentAdds answers; null where the map is open
	// for another reason too, or the path has more than one name.

	/**
	 * @return Certainty::*|null
	 */
	public function getPresenceIfClosed(): ?string
	{
		return $this->presenceIfClosed;
	}

}
