<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Forms;

/**
 * One form scope opened in a template by {form X}, {formContext X} or <form n:name="X">, with the control references
 * it is the innermost open scope of.
 *
 * @phpstan-type FormSiteData array{formName: string|null, line: int, references: list<ControlReferenceData>, outlets: list<FormOutletData>, scope: bool, scopeBlock: string|null}
 * @phpstan-import-type ControlReferenceData from ControlReference
 * @phpstan-import-type FormOutletData from FormOutlet
 */
final class FormSite
{

	private ?string $formName;

	private int $line;

	/** @var list<ControlReference> */
	private array $references;

	/** @var list<FormOutlet> */
	private array $outlets;

	private bool $scope;

	private ?string $scopeBlock;

	/**
	 * @param list<ControlReference> $references
	 * @param list<FormOutlet> $outlets
	 */
	public function __construct(
		?string $formName,
		int $line,
		array $references,
		array $outlets = [],
		bool $scope = false,
		?string $scopeBlock = null
	)
	{
		$this->formName = $formName;
		$this->line = $line;
		$this->references = $references;
		$this->outlets = $outlets;
		$this->scope = $scope;
		$this->scopeBlock = $scopeBlock;
	}

	/**
	 * @param FormSiteData $data
	 */
	public static function fromArray(array $data): self
	{
		$references = [];
		foreach ($data['references'] as $reference) {
			$references[] = ControlReference::fromArray($reference);
		}

		$outlets = [];
		foreach ($data['outlets'] as $outlet) {
			$outlets[] = FormOutlet::fromArray($outlet);
		}

		return new self(
			$data['formName'],
			$data['line'],
			$references,
			$outlets,
			$data['scope'],
			$data['scopeBlock'],
		);
	}

	/**
	 * @return FormSiteData
	 */
	public function toArray(): array
	{
		$references = [];
		foreach ($this->references as $reference) {
			$references[] = $reference->toArray();
		}

		$outlets = [];
		foreach ($this->outlets as $outlet) {
			$outlets[] = $outlet->toArray();
		}

		return [
			'formName' => $this->formName,
			'line' => $this->line,
			'references' => $references,
			'outlets' => $outlets,
			'scope' => $this->scope,
			'scopeBlock' => $this->scopeBlock,
		];
	}

	public function getFormName(): ?string
	{
		return $this->formName;
	}

	public function getLine(): int
	{
		return $this->line;
	}

	/**
	 * @return list<ControlReference>
	 */
	public function getReferences(): array
	{
		return $this->references;
	}

	/**
	 * @return list<FormOutlet>
	 */
	public function getOutlets(): array
	{
		return $this->outlets;
	}

	/**
	 * Whether the scope is a `{form scope x}` outside every form of the template: the container x of the form open
	 * where the template is rendered, the form component x where none is.
	 */
	public function isScope(): bool
	{
		return $this->scope;
	}

	/**
	 * The region a `{form scope x}` stands in, as of FormRegion::getBlock().
	 */
	public function getScopeBlock(): ?string
	{
		return $this->scopeBlock;
	}

}
