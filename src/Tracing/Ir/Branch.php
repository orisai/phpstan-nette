<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

// Exactly one arm runs; an if without else and a switch without default end in an empty arm, a match without default
// in one throwing.
/**
 * @internal
 */
final class Branch implements Node
{

	public const KIND_IF = 'if';

	public const KIND_SWITCH = 'switch';

	public const KIND_EXPRESSION = 'expression';

	public const KIND_MATCH = 'match';

	/** @var self::KIND_* */
	private string $kind;

	/** @var list<Arm> */
	private array $arms;

	/**
	 * @param self::KIND_* $kind
	 * @param list<Arm> $arms
	 */
	public function __construct(string $kind, array $arms)
	{
		$this->kind = $kind;
		$this->arms = $arms;
	}

	/**
	 * @return self::KIND_*
	 */
	public function getKind(): string
	{
		return $this->kind;
	}

	/**
	 * @return list<Arm>
	 */
	public function getArms(): array
	{
		return $this->arms;
	}

}
