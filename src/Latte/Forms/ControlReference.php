<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Forms;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use function array_map;
use function array_slice;
use function count;

/**
 * One lexical reference to a control on the form opened by the enclosing FormSite, or on the one open where a FormRegion
 * is rendered, resolved against no PHP class.
 *
 * @phpstan-type ControlReferenceData array{kind: self::KIND_*, name: string|null, containerPath: list<string>, line: int, guarded: bool, dynamicNames: list<array{int, string}>, ofFormVariable: bool, proofs: list<ExistenceProofData>, ofLabel: bool}
 * @phpstan-import-type ExistenceProofData from ExistenceProof
 */
final class ControlReference
{

	public const KIND_INPUT = 'input';

	public const KIND_INPUT_ERROR = 'inputError';

	public const KIND_LABEL = 'label';

	public const KIND_NAME_ATTR = 'nameAttr';

	public const KIND_CONTAINER = 'container';

	/** @var self::KIND_* */
	private string $kind;

	private ?string $name;

	/** @var list<string> */
	private array $containerPath;

	private int $line;

	private bool $guarded;

	/** @var list<array{int, string}> */
	private array $dynamicNames;

	private bool $ofFormVariable;

	/** @var list<ExistenceProof> */
	private array $proofs;

	/** @var list<ExistenceProof> */
	private array $passed;

	private bool $ofLabel;

	/**
	 * @param self::KIND_* $kind
	 * @param list<string> $containerPath
	 * @param list<array{int, string}> $dynamicNames
	 * @param list<ExistenceProof> $proofs
	 * @param list<ExistenceProof> $passed known of the analysed template only, so not part of the stored data
	 * @param bool $ofLabel an n:name on a <label>
	 */
	public function __construct(
		string $kind,
		?string $name,
		array $containerPath,
		int $line,
		bool $guarded = false,
		array $dynamicNames = [],
		bool $ofFormVariable = false,
		array $proofs = [],
		array $passed = [],
		bool $ofLabel = false
	)
	{
		$this->kind = $kind;
		$this->name = $name;
		$this->containerPath = $containerPath;
		$this->line = $line;
		$this->guarded = $guarded;
		$this->dynamicNames = $dynamicNames;
		$this->ofFormVariable = $ofFormVariable;
		$this->proofs = $proofs;
		$this->passed = $passed;
		$this->ofLabel = $ofLabel;
	}

	/**
	 * @param ControlReferenceData $data
	 */
	public static function fromArray(array $data): self
	{
		return new self(
			$data['kind'],
			$data['name'],
			$data['containerPath'],
			$data['line'],
			$data['guarded'],
			$data['dynamicNames'],
			$data['ofFormVariable'],
			array_map(
				static fn (array $proof): ExistenceProof => ExistenceProof::fromArray($proof),
				$data['proofs'],
			),
			[],
			$data['ofLabel'],
		);
	}

	/**
	 * @return ControlReferenceData
	 */
	public function toArray(): array
	{
		return [
			'kind' => $this->kind,
			'name' => $this->name,
			'containerPath' => $this->containerPath,
			'line' => $this->line,
			'guarded' => $this->guarded,
			'dynamicNames' => $this->dynamicNames,
			'ofFormVariable' => $this->ofFormVariable,
			'proofs' => array_map(static fn (ExistenceProof $proof): array => $proof->toArray(), $this->proofs),
			'ofLabel' => $this->ofLabel,
		];
	}

	public function asGuarded(): self
	{
		$guarded = clone $this;
		$guarded->guarded = true;

		return $guarded;
	}

	public function asUnguarded(): self
	{
		$unguarded = clone $this;
		$unguarded->guarded = false;

		return $unguarded;
	}

	/**
	 * @return self::KIND_*
	 */
	public function getKind(): string
	{
		return $this->kind;
	}

	public function isOfLabel(): bool
	{
		return $this->ofLabel;
	}

	/**
	 * The name as written minus any ':'-separated control-part suffix, a '-' not split; null when the argument is no
	 * component-name pattern.
	 */
	public function getName(): ?string
	{
		return $this->name;
	}

	/**
	 * @return list<string> the enclosing {formContainer} chain, outermost first, one name segment per element
	 */
	public function getContainerPath(): array
	{
		return $this->containerPath;
	}

	public function getLine(): int
	{
		return $this->line;
	}

	/**
	 * @return list<array{int, string}> line and name pattern of each macro whose values are dynamic segments of the full path, this reference's own included
	 */
	public function getDynamicNames(): array
	{
		return $this->dynamicNames;
	}

	/** Whether an existence check naming this component encloses the reference; a guarded one is not reported. */
	public function isGuarded(): bool
	{
		return $this->guarded;
	}

	/** Whether `$form` where the reference stands is the form of the innermost form tag around it. */
	public function isOfFormVariable(): bool
	{
		return $this->ofFormVariable;
	}

	/**
	 * @return list<ExistenceProof> what existence checks around the block the reference stands in prove
	 */
	public function getProofs(): array
	{
		return $this->proofs;
	}

	/**
	 * @return list<ExistenceProof> what the checks and the reads before the reference prove
	 */
	public function getProofsAndPassed(): array
	{
		return [...$this->proofs, ...$this->passed];
	}

	/**
	 * Whether every path to the reference passes a read of the named component, which may still certainly be missing.
	 */
	public function isPassed(): bool
	{
		return ExistenceProof::anyCovers($this->passed, $this->path());
	}

	/**
	 * Whether a check proves the named component.
	 */
	public function isProven(): bool
	{
		return $this->provenDepth() === count($this->path());
	}

	/**
	 * How many components on the path to the named one the checks prove, the named one included.
	 */
	public function provenDepth(): int
	{
		$path = $this->path();
		for ($depth = $this->proofs === [] ? 0 : count($path); $depth > 0; $depth--) {
			if (ExistenceProof::anyCovers($this->proofs, array_slice($path, 0, $depth))) {
				return $depth;
			}
		}

		return 0;
	}

	/**
	 * @return non-empty-list<string>
	 */
	private function path(): array
	{
		return [...$this->containerPath, ...ComponentPath::split((string) $this->name)];
	}

}
