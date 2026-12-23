<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Forms;

use function array_map;

/**
 * What a template, or one of its blocks, names outside every form scope it opens itself: read from the form open where
 * the template or the block is rendered.
 *
 * @phpstan-type FormRegionData array{block: string|null, references: list<ControlReferenceData>, outlets: list<FormOutletData>}
 * @phpstan-import-type ControlReferenceData from ControlReference
 * @phpstan-import-type FormOutletData from FormOutlet
 */
final class FormRegion
{

	private ?string $block;

	/** @var list<ControlReference> */
	private array $references;

	/** @var list<FormOutlet> */
	private array $outlets;

	/**
	 * @param list<ControlReference> $references
	 * @param list<FormOutlet> $outlets
	 */
	public function __construct(?string $block, array $references, array $outlets)
	{
		$this->block = $block;
		$this->references = $references;
		$this->outlets = $outlets;
	}

	/**
	 * @param FormRegionData $data
	 */
	public static function fromArray(array $data): self
	{
		return new self(
			$data['block'],
			array_map(
				static fn (array $reference): ControlReference => ControlReference::fromArray($reference),
				$data['references'],
			),
			array_map(static fn (array $outlet): FormOutlet => FormOutlet::fromArray($outlet), $data['outlets']),
		);
	}

	/**
	 * @return FormRegionData
	 */
	public function toArray(): array
	{
		return [
			'block' => $this->block,
			'references' => array_map(
				static fn (ControlReference $reference): array => $reference->toArray(),
				$this->references,
			),
			'outlets' => array_map(static fn (FormOutlet $outlet): array => $outlet->toArray(), $this->outlets),
		];
	}

	/**
	 * The innermost block or the define holding the region, null for the template's main body; an unnamed define is ''.
	 */
	public function getBlock(): ?string
	{
		return $this->block;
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

}
