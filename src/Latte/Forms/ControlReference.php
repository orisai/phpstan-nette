<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Forms;

/**
 * One lexical reference to a control on the form opened by the enclosing FormSite, or on the one open where a FormRegion
 * is rendered, resolved against no PHP class.
 *
 * @phpstan-type ControlReferenceData array{kind: self::KIND_*, name: string|null, containerPath: list<string>, line: int, guarded: bool, dynamicNames: list<array{int, string}>}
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

	/**
	 * @param self::KIND_* $kind
	 * @param list<string> $containerPath
	 * @param list<array{int, string}> $dynamicNames
	 */
	public function __construct(
		string $kind,
		?string $name,
		array $containerPath,
		int $line,
		bool $guarded = false,
		array $dynamicNames = []
	)
	{
		$this->kind = $kind;
		$this->name = $name;
		$this->containerPath = $containerPath;
		$this->line = $line;
		$this->guarded = $guarded;
		$this->dynamicNames = $dynamicNames;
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
		];
	}

	public function asGuarded(): self
	{
		return new self($this->kind, $this->name, $this->containerPath, $this->line, true, $this->dynamicNames);
	}

	/**
	 * @return self::KIND_*
	 */
	public function getKind(): string
	{
		return $this->kind;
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

}
