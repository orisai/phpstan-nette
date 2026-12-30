<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use Nette\Application\UI\Component;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Analyser\SpecifiedTypes;
use PHPStan\Analyser\TypeSpecifier;
use PHPStan\Analyser\TypeSpecifierAwareExtension;
use PHPStan\Analyser\TypeSpecifierContext;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\MethodTypeSpecifyingExtension;
use function strtolower;

/**
 * Narrows the read `$c['x']` where `$c->offsetExists('x')`, which `isset($c['x'])` calls, is true, as isset() narrows
 * it.
 */
final class ComponentOffsetExistsTypeSpecifyingExtension implements MethodTypeSpecifyingExtension, TypeSpecifierAwareExtension
{

	private TypeSpecifier $typeSpecifier;

	public function getClass(): string
	{
		return Component::class;
	}

	public function setTypeSpecifier(TypeSpecifier $typeSpecifier): void
	{
		$this->typeSpecifier = $typeSpecifier;
	}

	public function isMethodSupported(
		MethodReflection $methodReflection,
		MethodCall $node,
		TypeSpecifierContext $context
	): bool
	{
		return strtolower($methodReflection->getName()) === 'offsetexists'
			&& $context->true()
			&& !$node->isPartialFunctionApplication()
			&& isset($node->getArgs()[0])
			&& !$node->getArgs()[0]->unpack;
	}

	public function specifyTypes(
		MethodReflection $methodReflection,
		MethodCall $node,
		Scope $scope,
		TypeSpecifierContext $context
	): SpecifiedTypes
	{
		$read = new ArrayDimFetch($node->var, $node->getArgs()[0]->value);

		return $this->typeSpecifier->create($read, $scope->getNativeType($read), $context, $scope)->setRootExpr($node);
	}

}
