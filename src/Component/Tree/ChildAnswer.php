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

	/**
	 * @param list<string> $classes
	 * @param Certainty::* $presence
	 * @param list<string> $openReasons
	 * @param list<string> $readFiles
	 */
	public function __construct(array $classes, string $presence, array $openReasons, array $readFiles = [])
	{
		$this->classes = $classes;
		$this->presence = $presence;
		$this->openReasons = $openReasons;
		$this->readFiles = $readFiles;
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

}
