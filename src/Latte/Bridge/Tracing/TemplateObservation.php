<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

// A render of a template object on a path: what was registered on it at that moment, and - shared by every path
// continuing from it - what got registered on it only afterwards.
final class TemplateObservation
{

	private int $id;

	private string $identity;

	private ?string $entry;

	private ?string $view;

	private ?string $file;

	private bool $conventional;

	private ?string $fileSite;

	private TemplateRegistry $registry;

	/** @var array{file: string, line: int, class: string|null}|null */
	private ?array $site;

	/** @var list<string> */
	private array $through;

	/** @var array<TemplateRegistry::FILTER|TemplateRegistry::FUNCTION|TemplateRegistry::TAG|TemplateRegistry::VARIABLE, array<string, true>> */
	private array $late = [
		TemplateRegistry::FILTER => [],
		TemplateRegistry::FUNCTION => [],
		TemplateRegistry::TAG => [],
		TemplateRegistry::VARIABLE => [],
	];

	/**
	 * @param array{file: string, line: int, class: string|null}|null $site
	 * @param list<string> $through
	 */
	public function __construct(
		int $id,
		string $identity,
		?string $entry,
		?string $view,
		?string $file,
		bool $conventional,
		TemplateRegistry $registry,
		?string $fileSite = null,
		?array $site = null,
		array $through = []
	)
	{
		$this->through = $through;
		$this->site = $site;
		$this->fileSite = $fileSite;
		$this->conventional = $conventional;
		$this->id = $id;
		$this->identity = $identity;
		$this->entry = $entry;
		$this->view = $view;
		$this->file = $file;
		$this->registry = $registry;
	}

	public function getId(): int
	{
		return $this->id;
	}

	public function getIdentity(): string
	{
		return $this->identity;
	}

	public function getEntry(): ?string
	{
		return $this->entry;
	}

	public function getView(): ?string
	{
		return $this->view;
	}

	public function getFile(): ?string
	{
		return $this->file;
	}

	// A presenter's own template sent without a file: the convention template of its view.
	public function isConventional(): bool
	{
		return $this->conventional;
	}

	// The setFile() site (LatteTraceHooks::getSites()) whose file the renderer's own template renders, null for the
	// file it was created with.
	public function getFileSite(): ?string
	{
		return $this->fileSite;
	}

	// The statement rendering the template, null for a presenter's template Nette sends.

	/**
	 * @return array{file: string, line: int, class: string|null}|null
	 */
	public function getSite(): ?array
	{
		return $this->site;
	}

	// The calls the render is inside of, innermost first, each where it is written (TemplateEffects::entering()).

	/**
	 * @return list<string>
	 */
	public function getThrough(): array
	{
		return $this->through;
	}

	public function getRegistry(): TemplateRegistry
	{
		return $this->registry;
	}

	/**
	 * @param TemplateRegistry::FILTER|TemplateRegistry::FUNCTION|TemplateRegistry::TAG $type
	 */
	public function registeredAfterwards(string $type, string $name): void
	{
		if (!isset($this->registry->getCallables($type)[$name])) {
			$this->late[$type][$name] = true;
		}
	}

	public function assignedAfterwards(string $name): void
	{
		if (!isset($this->registry->getVariables()[$name])) {
			$this->late[TemplateRegistry::VARIABLE][$name] = true;
		}
	}

	/**
	 * @param TemplateRegistry::FILTER|TemplateRegistry::FUNCTION|TemplateRegistry::TAG|TemplateRegistry::VARIABLE $type
	 * @return list<string>
	 */
	public function getLate(string $type): array
	{
		$names = [];
		foreach ($this->late[$type] as $name => $_) {
			$names[] = $name;
		}

		return $names;
	}

}
