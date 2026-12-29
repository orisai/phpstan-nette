<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use function strcasecmp;

/**
 * The declarations of the functions and methods calls run.
 */
final class CalleeBodies
{

	private Parser $parser;

	public function __construct(Parser $parser)
	{
		$this->parser = $parser;
	}

	/**
	 * @return FunctionLike|null null for one without a body or not found in the file
	 */
	public function of(Callee $callee, string $file): ?FunctionLike
	{
		$class = $callee->getDeclaringClass();
		$name = $callee->getName();
		$finder = new NodeFinder();
		$nodes = $this->parser->parseFile($file);
		if ($class === null) {
			$function = $finder->findFirst(
				$nodes,
				static fn (Node $node): bool => $node instanceof Function_
					&& strcasecmp(DeclaredNames::ofFunction($node), $name) === 0,
			);

			return $function instanceof Function_ ? $function : null;
		}

		$declaration = $finder->findFirst(
			$nodes,
			static fn (Node $node): bool => $node instanceof ClassLike
				&& strcasecmp(DeclaredNames::ofClass($node) ?? '', $class) === 0,
		);

		$method = $declaration instanceof ClassLike ? $declaration->getMethod($name) : null;

		return $method instanceof ClassMethod && $method->stmts !== null ? $method : null;
	}

}
