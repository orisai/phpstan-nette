<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Component\Tree\OffsetGetOverride;
use OriPhpstan\Nette\Component\Tree\OverrideSource;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use function in_array;
use function ltrim;

/**
 * The override a template's read of a child of its renderer runs: `$control['x']`, and a form or a container a form
 * macro opened, which Nette reads from the renderer by an offset.
 */
final class RendererOverrides implements OverrideSource
{

	private ConfigurationGuard $guard;

	private TemplateRenderers $renderers;

	private ReflectionProvider $reflectionProvider;

	private Parser $parser;

	public function __construct(
		ConfigurationGuard $guard,
		TemplateRenderers $renderers,
		ReflectionProvider $reflectionProvider,
		Parser $parser
	)
	{
		$this->parser = $parser;
		$this->guard = $guard;
		$this->renderers = $renderers;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function overrideOf(Expr $read, Scope $scope): ?array
	{
		if (
			!TemplatePath::is($scope->getFile())
			|| !$this->guard->isLatteEnabled()
			|| !$this->guard->isLatteDiscoveryEnabled()
		) {
			return null;
		}

		$renderers = $this->renderersReadBy($read, $scope);
		if ($renderers === []) {
			return null;
		}

		$classes = [];
		foreach ($renderers as $class) {
			if ($this->reflectionProvider->hasClass($class)) {
				$classes[] = $this->reflectionProvider->getClass($class);
			}
		}

		return OffsetGetOverride::ofAny($classes) ?? [null, false];
	}

	public function bodyAt(Scope $scope): ?ClassMethod
	{
		$function = $scope->getFunction();
		if ($function === null || !TemplatePath::is($scope->getFile()) || !$this->guard->isLatteEnabled()) {
			return null;
		}

		foreach ($this->parser->parseFile($scope->getFile()) as $statement) {
			$method = $statement instanceof Class_ ? $statement->getMethod($function->getName()) : null;
			if ($method !== null) {
				return $method;
			}
		}

		return null; // @codeCoverageIgnore the compiled class declares the method its scope is in
	}

	/**
	 * @return list<string>
	 */
	private function renderersReadBy(Expr $read, Scope $scope): array
	{
		if ($read instanceof StaticCall) {
			return $read->class instanceof Name
				&& ltrim($read->class->toString(), '\\') === Helpers::class
				&& $read->name instanceof Identifier
				&& in_array($read->name->toString(), ['form', 'formContainer'], true)
				? $this->renderers->linkingClassesOf($scope)
				: [];
		}

		if (
			!$read instanceof ArrayDimFetch
			|| !$read->var instanceof Variable
			|| !in_array($read->var->name, [RendererRead::CONTROL, RendererRead::PRESENTER], true)
		) {
			return [];
		}

		$type = $scope->getType($read->var);
		$classes = [];
		foreach ($this->renderers->classesOf($scope, $read->var->name) as $class) {
			if (!$type->isSuperTypeOf(new ObjectType($class))->no()) {
				$classes[] = $class;
			}
		}

		return $classes;
	}

}
