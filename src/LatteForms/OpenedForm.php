<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\Latte\Forms\ExistenceGuard;
use OriPhpstan\Nette\Latte\Forms\FormOutlet;
use function array_map;
use function implode;
use function serialize;

/**
 * One form a tag may find open: the component name and the template whose {form} opened it, with the containers,
 * dynamic names and existence checks between them.
 */
final class OpenedForm
{

	private string $template;

	private string $formName;

	/** @var list<string> */
	private array $containerPath;

	/** @var list<array{string, int, string}> */
	private array $dynamicNames;

	/** @var list<list<string>|null> */
	private array $guards;

	private bool $possible;

	private bool $ofPossibleRenderers;

	private ?int $valueLine;

	/**
	 * @param list<string> $containerPath
	 * @param list<array{string, int, string}> $dynamicNames template, line and name pattern of each tag naming a container dynamically
	 * @param list<list<string>|null> $guards
	 */
	public function __construct(
		string $template,
		string $formName,
		array $containerPath = [],
		array $dynamicNames = [],
		array $guards = [],
		bool $possible = false,
		bool $ofPossibleRenderers = false,
		?int $valueLine = null
	)
	{
		$this->template = $template;
		$this->formName = $formName;
		$this->containerPath = $containerPath;
		$this->dynamicNames = $dynamicNames;
		$this->guards = $guards;
		$this->possible = $possible;
		$this->ofPossibleRenderers = $ofPossibleRenderers;
		$this->valueLine = $valueLine;
	}

	public static function ofPossibleRenderers(string $template, string $formName): self
	{
		return new self($template, $formName, [], [], [], true, true);
	}

	/**
	 * The form the value of a `{form $form}` on the line is.
	 */
	public static function ofValue(string $template, int $line): self
	{
		return new self($template, '', [], [], [], false, false, $line);
	}

	/**
	 * Whether only a tag computing its target may render the tags in the form.
	 */
	public function isPossible(): bool
	{
		return $this->possible;
	}

	public function asPossible(): self
	{
		return new self(
			$this->template,
			$this->formName,
			$this->containerPath,
			$this->dynamicNames,
			$this->guards,
			true,
			$this->ofPossibleRenderers,
			$this->valueLine,
		);
	}

	/**
	 * Whether the form is of the renderers only a tag computing its target may reach the opening template from.
	 */
	public function isOfPossibleRenderers(): bool
	{
		return $this->ofPossibleRenderers;
	}

	/**
	 * The line of the `{form $form}`, null for a form opened by its name.
	 */
	public function getValueLine(): ?int
	{
		return $this->valueLine;
	}

	/**
	 * @param string $formName the value as the template writes it
	 */
	public function named(string $formName): self
	{
		$named = clone $this;
		$named->formName = $formName;

		return $named;
	}

	public function getTemplate(): string
	{
		return $this->template;
	}

	public function getFormName(): string
	{
		return $this->formName;
	}

	/**
	 * @return list<string>
	 */
	public function getContainerPath(): array
	{
		return $this->containerPath;
	}

	/**
	 * @return list<array{string, int, string}>
	 */
	public function getDynamicNames(): array
	{
		return $this->dynamicNames;
	}

	/**
	 * The form as a template or a block rendered at the outlet finds it.
	 */
	public function at(string $template, FormOutlet $outlet): self
	{
		return new self(
			$this->template,
			$this->formName,
			[...$this->containerPath, ...$outlet->getContainerPath()],
			[
				...$this->dynamicNames,
				...array_map(
					static fn (array $name): array => [$template, $name[0], $name[1]],
					$outlet->getDynamicNames(),
				),
			],
			[...$this->guards, ...$outlet->getGuards()],
			$this->possible,
			$this->ofPossibleRenderers,
			$this->valueLine,
		);
	}

	/**
	 * @param list<string> $path
	 */
	public function below(array $path): self
	{
		return new self(
			$this->template,
			$this->formName,
			[...$this->containerPath, ...$path],
			$this->dynamicNames,
			$this->guards,
			$this->possible,
			$this->ofPossibleRenderers,
			$this->valueLine,
		);
	}

	/**
	 * The reference with its path from the form.
	 */
	public function resolve(ControlReference $reference): ControlReference
	{
		$containerPath = [...$this->containerPath, ...$reference->getContainerPath()];

		return new ControlReference(
			$reference->getKind(),
			$reference->getName(),
			$containerPath,
			$reference->getLine(),
			$reference->isGuarded() || ExistenceGuard::covers($this->guards, $containerPath, $reference->getName()),
			$reference->getDynamicNames(),
		);
	}

	/**
	 * The name of the form and the containers, the same for every opening of one form at one path.
	 */
	public function path(): string
	{
		return implode(
			"\0",
			[
				$this->valueLine === null ? $this->formName : $this->template . "\0" . $this->valueLine,
				...$this->containerPath,
			],
		);
	}

	public function identity(): string
	{
		return serialize([
			$this->template,
			$this->formName,
			$this->containerPath,
			$this->dynamicNames,
			$this->guards,
			$this->possible,
			$this->ofPossibleRenderers,
			$this->valueLine,
		]);
	}

}
