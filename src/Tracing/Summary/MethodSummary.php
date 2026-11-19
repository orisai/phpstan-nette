<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Summary;

use OriPhpstan\Nette\Tracing\Ir\Branch;
use OriPhpstan\Nette\Tracing\Ir\Leaf;
use OriPhpstan\Nette\Tracing\Ir\Loop;
use OriPhpstan\Nette\Tracing\Ir\Node;
use OriPhpstan\Nette\Tracing\Ir\TryNode;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Stmt;

// The ordered program of one function-like body, built from its syntax alone: no scope and no asking class.
final class MethodSummary
{

	/** @var list<Node> */
	private array $program;

	/** @var list<Closure|ArrowFunction> */
	private array $closures;

	/** @var list<MethodCall|StaticCall> */
	private array $allCalls;

	/** @var list<array{Stmt, bool}>|null */
	private ?array $leaves = null;

	private bool $generator;

	private bool $jumps;

	/**
	 * @param list<Node> $program
	 * @param list<Closure|ArrowFunction> $closures
	 * @param list<MethodCall|StaticCall> $allCalls
	 */
	public function __construct(
		array $program,
		array $closures,
		array $allCalls,
		bool $generator = false,
		bool $jumps = false
	)
	{
		$this->generator = $generator;
		$this->jumps = $jumps;
		$this->program = $program;
		$this->closures = $closures;
		$this->allCalls = $allCalls;
	}

	/**
	 * @return list<Node>
	 */
	public function getProgram(): array
	{
		return $this->program;
	}

	// The body yields: calling it creates a generator, which runs the body as it is iterated.
	public function isGenerator(): bool
	{
		return $this->generator;
	}

	// The body jumps to a label (`goto`): its program does not say which statements run, so it is not read.
	public function jumps(): bool
	{
		return $this->jumps;
	}

	/**
	 * @return list<Closure|ArrowFunction>
	 */
	public function getClosures(): array
	{
		return $this->closures;
	}

	// Every method and static call of the body, closures included, in source order.

	/**
	 * @return list<MethodCall|StaticCall>
	 */
	public function getAllCalls(): array
	{
		return $this->allCalls;
	}

	// The statements of the body in source order, each with whether a branch, a loop or a catch holds it.

	/**
	 * @return list<array{Stmt, bool}>
	 */
	public function getLeaves(): array
	{
		if ($this->leaves === null) {
			$leaves = [];
			self::collectLeaves($this->program, false, $leaves);
			$this->leaves = $leaves;
		}

		return $this->leaves;
	}

	// The statements of a part of a program, as getLeaves() flattens the whole.

	/**
	 * @param list<Node> $program
	 * @return list<array{Stmt, bool}>
	 */
	public static function leavesOf(array $program): array
	{
		$leaves = [];
		self::collectLeaves($program, false, $leaves);

		return $leaves;
	}

	/**
	 * @param list<Node> $program
	 * @param list<array{Stmt, bool}> $leaves
	 */
	private static function collectLeaves(array $program, bool $conditional, array &$leaves): void
	{
		foreach ($program as $node) {
			if ($node instanceof Leaf) {
				$leaves[] = [$node->getStmt(), $conditional];
			} elseif ($node instanceof Branch) {
				if ($node->getKind() === Branch::KIND_EXPRESSION || $node->getKind() === Branch::KIND_MATCH) {
					continue;
				}

				foreach ($node->getArms() as $arm) {
					self::collectLeaves($arm->getTest(), true, $leaves);
					self::collectLeaves($arm->getBody(), true, $leaves);
				}
			} elseif ($node instanceof Loop) {
				self::collectLeaves($node->getBody(), true, $leaves);
			} elseif ($node instanceof TryNode) {
				self::collectLeaves($node->getBody(), $conditional, $leaves);
				foreach ($node->getCatches() as $catch) {
					self::collectLeaves($catch, true, $leaves);
				}

				$finally = $node->getFinally();
				if ($finally !== null) {
					self::collectLeaves($finally, $conditional, $leaves);
				}
			}
		}
	}

}
