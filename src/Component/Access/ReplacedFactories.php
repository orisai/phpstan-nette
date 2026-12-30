<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Trace\VendorBoundary;
use PHPStan\Node\MethodReturnStatementsNode;

/**
 * The factories of a class replacing those of its parent classes. One giving what the parent class's factory gave
 * replaces nothing: what it does with the component is judged where it does it.
 */
final class ReplacedFactories
{

	private ComponentScopes $scopes;

	private ScopeUses $uses;

	private Positions $positions;

	private VendorBoundary $boundary;

	/**
	 * @param list<string> $firstPartyPaths
	 */
	public function __construct(
		ComponentScopes $scopes,
		ScopeUses $uses,
		Positions $positions,
		array $firstPartyPaths
	)
	{
		$this->uses = $uses;
		$this->scopes = $scopes;
		$this->positions = $positions;
		$this->boundary = VendorBoundary::ofPaths($firstPartyPaths);
	}

	public function of(MethodReturnStatementsNode $node): ?ReplacedFactory
	{
		$method = $node->getMethodReflection()->getName();
		$name = ContainerLazyRead::childNameOfFactory($method);
		$class = $node->getClassReflection();
		$parent = $class->getParentClass();
		if (
			$name === null
			|| $parent === null
			|| !$this->scopes->isScope($parent)
			|| !$parent->hasNativeMethod($method)
			|| $parent->getNativeReflection()->getMethod($method)->isAbstract()
			|| $this->givesParents($node, $name)
		) {
			return null;
		}

		$definer = $parent->getNativeMethod($method)->getDeclaringClass();
		$file = $definer->getFileName();

		return new ReplacedFactory(
			$this->scopes,
			$this->uses,
			$name,
			$class,
			$parent,
			$definer,
			$file !== null && $this->boundary->isFirstParty($file),
			$node->getStartLine(),
		);
	}

	private function givesParents(MethodReturnStatementsNode $node, string $name): bool
	{
		foreach ($node->getReturnStatements() as $return) {
			$given = $return->getReturnNode()->expr;
			if ($given === null || !$this->positions->isOfParentFactory($given, $name, $return->getScope())) {
				return false;
			}
		}

		return $node->getReturnStatements() !== [];
	}

}
