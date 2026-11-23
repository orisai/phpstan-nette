<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing;

use OriPhpstan\Nette\Tracing\Compose\Frame;
use PhpParser\Node\Expr;

final class AppendedHandlers
{

	/** @var list<array{0: Expr, 1: Frame, 2?: array<string, array<string, true>>}> */
	private array $handlers;

	/** @var list<string> */
	private array $files;

	/**
	 * @param list<array{0: Expr, 1: Frame, 2?: array<string, array<string, true>>}> $handlers
	 * @param list<string> $files
	 */
	public function __construct(array $handlers = [], array $files = [])
	{
		$this->handlers = $handlers;
		$this->files = $files;
	}

	/**
	 * @return list<array{0: Expr, 1: Frame, 2?: array<string, array<string, true>>}>
	 */
	public function getHandlers(): array
	{
		return $this->handlers;
	}

	/**
	 * The files the handlers were read from, which the result of the trace depends on.
	 *
	 * @return list<string>
	 */
	public function getFiles(): array
	{
		return $this->files;
	}

}
