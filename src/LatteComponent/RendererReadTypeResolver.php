<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Component\Type\ComponentTypeNarrowing;
use OriPhpstan\Nette\Component\Type\ReadNarrowing;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name\FullyQualified;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function spl_object_id;

// A template's read of a child of its renderer is the read on each class rendering the template, joined: the type the
// rest of the analysis gives the same read with the renderer variable narrowed to that class (TemplateRenderers: in an
// open project a subclass of another renderer is read as that renderer), where the template's own `$control` is the
// renderers' common ancestor. A read
// inside a form is the Forms shape's, a renderer whose read is the component model's own IComponent leaves the read to
// the rest of the analysis, and a join of the classes that type already has keeps it, with its carrier.
final class RendererReadTypeResolver implements ExpressionTypeResolverExtension
{

	private const FORMS_CONTAINER = 'Nette\Forms\Container';

	private ConfigurationGuard $guard;

	private TemplateRenderers $renderers;

	private ReadNarrowing $narrowing;

	private bool $enabled;

	/** @var array<string, true> */
	private array $resolving = [];

	/**
	 * @param list<ComponentTypeNarrowing> $narrowings
	 */
	public function __construct(ConfigurationGuard $guard, TemplateRenderers $renderers, array $narrowings)
	{
		// Type extensions are built before the reflection provider knows the analysed paths, so validate on first use.
		$this->guard = $guard;
		$this->renderers = $renderers;
		$this->narrowing = new ReadNarrowing($narrowings);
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

		$key = $scope->getFile() . '|' . spl_object_id($expr);
		if (isset($this->resolving[$key])) {
			return null;
		}

		$this->guard->validate();
		$this->resolving[$key] = true;
		try {
			return $this->resolve($expr, $read, $scope);
		} finally {
			unset($this->resolving[$key]);
		}
	}

	private function resolve(Expr $expr, RendererRead $read, Scope $scope): ?Type
	{
		$classes = $this->renderers->classesOf($scope, $read->getVariable());
		$rendererType = $scope->getType(new Variable($read->getVariable()));
		if ($classes === [] || !$rendererType->isNull()->no()) {
			return null;
		}

		if (
			$read->getPrefix() !== []
			&& ($expr instanceof ArrayDimFetch || $expr instanceof MethodCall)
			&& !(new ObjectType(self::FORMS_CONTAINER))->isSuperTypeOf($scope->getType($expr->var))->no()
		) {
			return null;
		}

		$types = [];
		foreach ($classes as $class) {
			if (!$rendererType->isSuperTypeOf(new ObjectType($class))->yes()) {
				return null;
			}

			$type = $scope->filterByTruthyValue(
				new Instanceof_(new Variable($read->getVariable()), new FullyQualified($class)),
			)->getType($expr);
			if (!ReadNarrowing::knows($type)) {
				return null;
			}

			$types[] = $type;
		}

		$joined = TypeCombinator::union(...$types);
		$would = $scope->getType($expr);
		$narrowed = $this->narrowing->narrowedRead($would, $joined);
		if ($narrowed !== null) {
			return $narrowed;
		}

		// Answered rather than declined, as the component area's resolver does: a resolver after this one re-entering
		// the scope would otherwise take this one's answer.
		return ReadNarrowing::sameClasses($would, $joined) ? $would : $joined;
	}

}
