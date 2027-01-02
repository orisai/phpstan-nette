<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use OriPhpstan\Nette\Component\Shape\CaughtReadNodeVisitor;
use OriPhpstan\Nette\Component\Shape\ChildRead;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Tree\FactoryThrows;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Error;
use PHPStan\Analyser\IgnoreErrorExtension;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CatchTypeNode;
use PHPStan\Parser\Parser;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function is_array;

/**
 * Ignores PHPStan's finding of a dead catch where the try reads a component whose factory declares the exception.
 */
final class FactoryExceptionCatchIgnoreExtension implements IgnoreErrorExtension
{

	private const DEAD_CATCH = 'catch.neverThrown';

	private Parser $parser;

	public function __construct(Parser $parser)
	{
		$this->parser = $parser;
	}

	public function shouldIgnore(Error $error, Node $node, Scope $scope): bool
	{
		// @phpstan-ignore phpstanApi.instanceofAssumption
		if ($error->getIdentifier() !== self::DEAD_CATCH || !$node instanceof CatchTypeNode) {
			return false;
		}

		$position = $node->getTypeNode()->getStartFilePos();
		$file = $this->parser->parseFile($scope->getFile());
		foreach ((new NodeFinder())->findInstanceOf($file, Expr::class) as $expr) {
			$catches = $expr->getAttribute(CaughtReadNodeVisitor::ATTRIBUTE);
			$earlier = [];
			$isCaughtHere = false;
			foreach (is_array($catches) ? $catches : [] as $catch) {
				foreach ($catch instanceof Catch_ ? $catch->types : [] as $type) {
					if ($type->getStartFilePos() === $position) {
						$isCaughtHere = true;
					} elseif ($type->getStartFilePos() < $position) {
						$earlier[] = $type;
					}
				}
			}

			if ($isCaughtHere && $this->mayThrow($expr, $node->getCaughtType(), $earlier, $scope)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a factory of a component the expression reads declares an exception the catch takes.
	 *
	 * @param list<Name> $earlier the classes the catches written before it take, those of a try inside included
	 */
	private function mayThrow(Expr $expr, Type $caught, array $earlier, Scope $scope): bool
	{
		$read = ChildRead::of($expr);
		if ($read === null) {
			return false;
		}

		$containers = TypeCombinator::removeNull($scope->getType($read[0]))->getObjectClassReflections();
		foreach ($containers === [] ? [] : ComponentPath::offsetNames($scope->getType($read[1])) as $name) {
			foreach (FactoryThrows::of($containers, $name, $scope)[0] as $thrown) {
				foreach ($earlier as $class) {
					$thrown = TypeCombinator::remove($thrown, new ObjectType($scope->resolveName($class)));
				}

				if (!$thrown instanceof NeverType && !$caught->isSuperTypeOf($thrown)->no()) {
					return true;
				}
			}
		}

		return false;
	}

}
