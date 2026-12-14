<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PHPStan\DependencyInjection\Container;

final class RichAttributeDecorator
{

	private Container $container;

	public function __construct(Container $container)
	{
		$this->container = $container;
	}

	/**
	 * Sets the node attributes PHPStan core rules such as ContinueBreakInLoopRule read, which only RichParser's
	 * visitors set and a .latte-derived AST never goes through.
	 *
	 * @param array<Stmt> $stmts
	 * @return array<Stmt>
	 */
	public function decorate(array $stmts): array
	{
		$traverser = new NodeTraverser();
		foreach ($this->container->getExtensionsCollection(NodeVisitor::class)->getAll() as $visitor) {
			$traverser->addVisitor($visitor);
		}

		/** @var array<Stmt> $decorated */
		$decorated = $traverser->traverse($stmts);

		return $decorated;
	}

}
