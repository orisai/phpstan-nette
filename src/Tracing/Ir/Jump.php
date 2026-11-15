<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

final class Jump implements Node
{

	public const RETURN = 'return';

	public const THROW = 'throw';

	public const EXIT = 'exit';

	public const BREAK = 'break';

	public const CONTINUE = 'continue';

	/** @var self::* */
	private string $kind;

	private int $levels;

	/**
	 * @param self::* $kind
	 */
	public function __construct(string $kind, int $levels = 1)
	{
		$this->kind = $kind;
		$this->levels = $levels;
	}

	/**
	 * @return self::*
	 */
	public function getKind(): string
	{
		return $this->kind;
	}

	public function getLevels(): int
	{
		return $this->levels;
	}

}
