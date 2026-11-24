<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Node\Expr\TypeExpr;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

// A template's read of a child of its renderer is the read on each class rendering the template, joined: the type the
// rest of the analysis gives the same read on an object of that class, so a factory a subclass overrides or declares
// alone is seen, where the template's own `$control` is the renderers' common ancestor.
final class RendererReadTypeResolver implements ExpressionTypeResolverExtension
{

	private ConfigurationGuard $guard;

	private TemplateRenderers $renderers;

	private bool $enabled;

	public function __construct(ConfigurationGuard $guard, TemplateRenderers $renderers)
	{
		// Type extensions are built before the reflection provider knows the analysed paths, so validate on first use.
		$this->guard = $guard;
		$this->renderers = $renderers;
		$this->enabled = $guard->isComponentEnabled() && $guard->isLatteEnabled() && $guard->isLatteDiscoveryEnabled();
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (
			!$this->enabled
			|| (!$expr instanceof ArrayDimFetch && !$expr instanceof MethodCall)
			|| !TemplatePath::is($scope->getFile())
		) {
			return null;
		}

		$read = RendererRead::of($expr, $scope);
		if (
			$read === null
			|| $scope->getType($read->getNameExpr())->getConstantStrings() === []
			|| $scope->hasExpressionType($expr)->yes()
		) {
			return null;
		}

		$this->guard->validate();
		$classes = $this->renderers->classesOf($scope, $read->getVariable());
		$rendererType = $scope->getType(new Variable($read->getVariable()));
		if ($classes === [] || !$rendererType->isNull()->no()) {
			return null;
		}

		$types = [];
		foreach ($classes as $class) {
			if (!$rendererType->isSuperTypeOf(new ObjectType($class))->yes()) {
				return null;
			}

			$types[] = $scope->getType(self::withRoot($expr, new TypeExpr(new ObjectType($class))));
		}

		return TypeCombinator::union(...$types);
	}

	// The same read with the renderer variable replaced.
	private static function withRoot(Expr $expr, Expr $root): Expr
	{
		if ($expr instanceof Variable) {
			return $root;
		}

		if ($expr instanceof ArrayDimFetch) {
			return new ArrayDimFetch(self::withRoot($expr->var, $root), $expr->dim);
		}

		if ($expr instanceof MethodCall) {
			return new MethodCall(self::withRoot($expr->var, $root), $expr->name, $expr->args);
		}

		return $expr;
	}

}
