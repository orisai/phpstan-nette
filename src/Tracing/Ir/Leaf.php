<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Ir;

use PhpParser\Node\Stmt;

// A statement a domain recognizer may read an effect off; the calls it contains precede it in the program.
final class Leaf implements Node
{

	private Stmt $stmt;

	public function __construct(Stmt $stmt)
	{
		$this->stmt = $stmt;
	}

	public function getStmt(): Stmt
	{
		return $this->stmt;
	}

}
