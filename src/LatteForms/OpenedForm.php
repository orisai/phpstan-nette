<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\Latte\Forms\ExistenceGuard;
use OriPhpstan\Nette\Latte\Forms\ExistenceProof;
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

	/** @var list<ExistenceProof> */
	private array $proofs = [];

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
		$possible = clone $this;
		$possible->possible = true;

		return $possible;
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
		$form = clone $this;
		$form->containerPath = [...$this->containerPath, ...$outlet->getContainerPath()];
		$form->dynamicNames = [
			...$this->dynamicNames,
			...array_map(
				static fn (array $name): array => [$template, $name[0], $name[1]],
				$outlet->getDynamicNames(),
			),
		];
		$form->guards = [...$this->guards, ...$outlet->getGuards()];
		$form->proofs = [...$this->proofs, ...$this->proven($outlet->getProofs())];

		return $form;
	}

	/**
	 * @param list<string> $path
	 */
	public function below(array $path): self
	{
		$form = clone $this;
		$form->containerPath = [...$this->containerPath, ...$path];

		return $form;
	}

	/**
	 * The reference with its path from the form and everything proven of the form there.
	 *
	 * @param list<ExistenceProof> $proofs what the checks in the reference's own code prove
	 * @param list<ExistenceProof> $passed what the reads before the reference prove
	 */
	public function resolve(ControlReference $reference, array $proofs = [], array $passed = []): ControlReference
	{
		$containerPath = [...$this->containerPath, ...$reference->getContainerPath()];

		return new ControlReference(
			$reference->getKind(),
			$reference->getName(),
			$containerPath,
			$reference->getLine(),
			$reference->isGuarded() || ExistenceGuard::covers($this->guards, $containerPath, $reference->getName()),
			$reference->getDynamicNames(),
			$reference->isOfFormVariable(),
			[...$this->proofs, ...$this->proven([...$reference->getProofs(), ...$proofs])],
			$this->proven($passed),
			$reference->isOfLabel(),
		);
	}

	/**
	 * @param list<ExistenceProof> $proofs of a place in the form
	 * @return list<ExistenceProof> of the form
	 */
	private function proven(array $proofs): array
	{
		$proven = [];
		foreach ($proofs as $proof) {
			$ofForm = $proof->inForm($this->valueLine === null ? $this->formName : null, $this->containerPath);
			if ($ofForm !== null) {
				$proven[] = $ofForm;
			}
		}

		return $proven;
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
			array_map(static fn (ExistenceProof $proof): array => $proof->toArray(), $this->proofs),
		]);
	}

}
