<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Shape\Certainty;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use function in_array;

/**
 * @phpstan-type Data array{list<string>, Certainty::*, list<string>, list<string>, Certainty::*|null, list<string>, bool, list<array{string, string}>, list<string>, bool, list<ContentData>}
 * @phpstan-import-type Data from ComponentContent as ContentData
 */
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

	/** @var list<array{string, string}> */
	private array $valueDependencies;

	/** @var list<string> */
	private array $closedTips;

	private bool $creatingEveryChild;

	/** @var list<ComponentContent> */
	private array $contents;

	/**
	 * @param list<string> $classes
	 * @param Certainty::* $presence
	 * @param list<string> $openReasons
	 * @param list<string> $readFiles
	 * @param Certainty::*|null $presenceIfClosed
	 * @param list<string> $instanceClasses
	 * @param list<array{string, string}> $valueDependencies
	 * @param list<string> $closedTips
	 * @param list<ComponentContent> $contents
	 */
	public function __construct(
		array $classes,
		string $presence,
		array $openReasons,
		array $readFiles = [],
		?string $presenceIfClosed = null,
		array $instanceClasses = [],
		bool $created = false,
		array $valueDependencies = [],
		array $closedTips = [],
		bool $creatingEveryChild = false,
		array $contents = []
	)
	{
		$this->contents = $contents;
		$this->creatingEveryChild = $creatingEveryChild;
		$this->valueDependencies = $valueDependencies;
		$this->closedTips = $closedTips;
		$this->classes = $classes;
		$this->presence = $presence;
		$this->openReasons = $openReasons;
		$this->readFiles = $readFiles;
		$this->presenceIfClosed = $presenceIfClosed;
		$this->instanceClasses = $instanceClasses;
		$this->created = $created;
	}

	/**
	 * The classes the child may be; empty when the trace knows none.
	 *
	 * @param Data $data
	 */
	public static function fromArray(array $data): self
	{
		$contents = [];
		foreach ($data[10] as $content) {
			$contents[] = new ComponentContent(...$content);
		}

		return new self(
			$data[0],
			$data[1],
			$data[2],
			$data[3],
			$data[4],
			$data[5],
			$data[6],
			$data[7],
			$data[8],
			$data[9],
			$contents,
		);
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

	/**
	 * The first-party files the answer was read from: an edit of one may change it.
	 *
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		return $this->readFiles;
	}

	/**
	 * The presence were the only children the trace does not name those the class's map may get after its constructor
	 * (ComponentAdds answers them), or for a longer path those the child holding the last name may get.
	 *
	 * @return Certainty::*|null null where the map is open for another reason too
	 */
	public function getPresenceIfClosed(): ?string
	{
		return $this->presenceIfClosed;
	}

	/**
	 * For a path of several names whose presence is pending, the classes of the child at the path before the last name:
	 * an object the trace created or an unreadable call returned, whose later adds decide.
	 *
	 * @return list<string>
	 */
	public function getInstanceClasses(): array
	{
		return $this->instanceClasses;
	}

	/**
	 * Whether every object the child may be is one the trace created with `new`, so that its classes are exact: no
	 * subclass's factory reaches it.
	 */
	public function isCreated(): bool
	{
		return $this->created;
	}

	/**
	 * Whether every object the child may be is a multiplier whose factory never gives null, so that reading or checking
	 * a child of it creates the child.
	 */
	public function isCreatingEveryChild(): bool
	{
		return $this->creatingEveryChild;
	}

	/**
	 * The child and what is inside it, a container before what it holds; empty unless the answer is of one name on an
	 * object of exactly the class.
	 *
	 * @return list<ComponentContent>
	 */
	public function getContents(): array
	{
		return $this->contents;
	}

	public function withCreatingEveryChild(bool $creatingEveryChild): self
	{
		$answer = clone $this;
		$answer->creatingEveryChild = $creatingEveryChild;

		return $answer;
	}

	/**
	 * The class hierarchy values the answer rests on: a subclass added or removed anywhere may change it.
	 *
	 * @return list<array{string, string}>
	 */
	public function getValueDependencies(): array
	{
		return $this->valueDependencies;
	}

	/**
	 * @param array{string, string} $dependency
	 */
	public function withValueDependency(array $dependency): self
	{
		if (in_array($dependency, $this->valueDependencies, true)) {
			return $this;
		}

		$answer = clone $this;
		$answer->valueDependencies[] = $dependency;

		return $answer;
	}

	/**
	 * @param array<array{string, string, string}> $dependencies the extension class and the key, each once, and the value
	 */
	public function withValueDependencies(array $dependencies): self
	{
		$known = [];
		foreach ($this->valueDependencies as [$extension, $key]) {
			$known[$extension . "\0" . $key] = true;
		}

		$answer = clone $this;
		foreach ($dependencies as [$extension, $key]) {
			if (!isset($known[$extension . "\0" . $key])) {
				$answer->valueDependencies[] = [$extension, $key];
			}
		}

		return $answer;
	}

	/**
	 * The tips of the closed project's answers the traces behind the answer rest on.
	 *
	 * @return list<string>
	 */
	public function getClosedTips(): array
	{
		return $this->closedTips;
	}

	/**
	 * The analysed file depends on the files the answer was read from and on the class hierarchy values it rests on.
	 */
	public function track(Scope $scope): void
	{
		if (!$scope instanceof DependencyTracker) {
			return; // @codeCoverageIgnore a Scope implementation other than PHPStan's
		}

		foreach ($this->readFiles as $file) {
			if ($file !== $scope->getFile()) {
				$scope->trackValueDependency(ComponentTreeValueExtension::class, $file);
			}
		}

		foreach ($this->valueDependencies as [$extension, $key]) {
			// @phpstan-ignore argument.type (a class-string of Finality::dependency())
			$scope->trackValueDependency($extension, $key);
		}
	}

	/**
	 * @return Data
	 */
	public function toArray(): array
	{
		$contents = [];
		foreach ($this->contents as $content) {
			$contents[] = $content->toArray();
		}

		return [
			$this->classes,
			$this->presence,
			$this->openReasons,
			$this->readFiles,
			$this->presenceIfClosed,
			$this->instanceClasses,
			$this->created,
			$this->valueDependencies,
			$this->closedTips,
			$this->creatingEveryChild,
			$contents,
		];
	}

}
