<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Forms;

// One syntactic reference to a control on the form opened by the enclosing FormSite. Purely
// lexical: nothing here is resolved against a PHP class, and getName() is null whenever the macro
// argument is not a component-name pattern (a call, a subtraction, a quoted non-name). A value in the
// name - an interpolated segment or a whole argument that is a value - is the segment
// ComponentNameSyntax::DYNAMIC_SEGMENT, and getDynamicNames() names the macros whose values are in the path.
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
	 * @param array{kind: self::KIND_*, name: string|null, containerPath: list<string>, line: int, guarded: bool, dynamicNames: list<array{int, string}>} $data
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
	 * @return array{kind: self::KIND_*, name: string|null, containerPath: list<string>, line: int, guarded: bool, dynamicNames: list<array{int, string}>}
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

	// The name exactly as written, minus any ':'-separated control-part suffix. A '-' is NOT split
	// here: vendor Latte leaves it in the offset literal and Nette\ComponentModel\Container's own
	// getComponent() is what explodes it into a nested lookup at runtime, so whether `a-b` names one
	// control or walks into a container is a resolution question, not a syntactic one.
	public function getName(): ?string
	{
		return $this->name;
	}

	// The lexical {formContainer} / n:formContainer chain enclosing this reference, outermost
	// first, one name segment per element (a container named 'a-b' is two). A reference inside a
	// container whose argument is not a name pattern is never emitted at all.

	/**
	 * @return list<string>
	 */
	public function getContainerPath(): array
	{
		return $this->containerPath;
	}

	public function getLine(): int
	{
		return $this->line;
	}

	// The line and name pattern of each macro whose values are dynamic segments of the full path, this
	// reference's own included: a dynamic segment is resolved only when the analysis of each of those macros
	// proves what it is.

	/**
	 * @return list<array{int, string}>
	 */
	public function getDynamicNames(): array
	{
		return $this->dynamicNames;
	}

	// Whether an existence check naming this same component encloses the reference -
	// n:ifset="$form['x']" / {ifset $form['x']}, which compile to the isset() the Forms extension's
	// own FormShapeUnknownAccessRule already exempts through ExistenceCheckMarkingNodeVisitor. The
	// guard is the author's declaration that presence is conditional, and offsetExists() throws for
	// nobody, so a consumer must not report a guarded reference.
	public function isGuarded(): bool
	{
		return $this->guarded;
	}

}
