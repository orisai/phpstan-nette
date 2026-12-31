<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

/**
 * What the code an argument is handed to does with it.
 */
final class HandedUse
{

	/** @var Action::*|null */
	private ?string $action;

	/** @var list<string|null> */
	private array $path;

	private ?ActionSite $site;

	private ?Callee $callee;

	/**
	 * @param Action::*|null $action null where the analysis does not see what is done
	 * @param list<string|null> $path the names from the argument down
	 * @param Callee|null $callee the function or method the site stands in
	 */
	public function __construct(?string $action, array $path, ?ActionSite $site, ?Callee $callee = null)
	{
		$this->callee = $callee;
		$this->action = $action;
		$this->path = $path;
		$this->site = $site;
	}

	public static function unseen(): self
	{
		return new self(null, [], null);
	}

	/**
	 * @return Action::*|null
	 */
	public function getAction(): ?string
	{
		return $this->action;
	}

	/**
	 * @return list<string|null>
	 */
	public function getPath(): array
	{
		return $this->path;
	}

	public function getCallee(): ?Callee
	{
		return $this->callee;
	}

	public function getSite(): ?ActionSite
	{
		return $this->site;
	}

	/**
	 * @param list<string|null> $path
	 */
	public function below(array $path): self
	{
		return new self($this->action, [...$path, ...$this->path], $this->site, $this->callee);
	}

}
