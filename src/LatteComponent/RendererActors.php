<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Component\Access\TemplateActors;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;

/**
 * The renderers of a template as the ones acting in it.
 */
final class RendererActors implements TemplateActors
{

	private TemplateRenderers $renderers;

	private ReflectionProvider $reflectionProvider;

	private bool $enabled;

	/** @var array<string, list<ClassReflection>> by template */
	private array $known = [];

	public function __construct(
		ConfigurationGuard $guard,
		TemplateRenderers $renderers,
		ReflectionProvider $reflectionProvider
	)
	{
		$this->renderers = $renderers;
		$this->reflectionProvider = $reflectionProvider;
		$this->enabled = $guard->isLatteEnabled() && $guard->isLatteDiscoveryEnabled();
	}

	public function isTemplate(Scope $scope): bool
	{
		return TemplatePath::is($scope->getFile());
	}

	public function renderersOf(Scope $scope): array
	{
		return $this->known[$scope->getFile()] ??= $this->findRenderers($scope);
	}

	public function presentersOf(Variable $variable, Scope $scope): ?array
	{
		if ($variable->name !== RendererRead::PRESENTER) {
			return null;
		}

		return $this->enabled ? $this->reflect($this->renderers->classesOf($scope, RendererRead::PRESENTER)) : [];
	}

	public function nameOfTag(StaticCall $call): ?Expr
	{
		return RendererRead::nameOfTag($call);
	}

	/**
	 * @return list<ClassReflection>
	 */
	private function findRenderers(Scope $scope): array
	{
		if (!$this->enabled) {
			return [];
		}

		$classes = $this->renderers->classesOf($scope, RendererRead::CONTROL);

		return $this->reflect($classes === [] ? $this->renderers->controlClassesOf($scope) : $classes);
	}

	/**
	 * @param list<string> $classes
	 * @return list<ClassReflection>
	 */
	private function reflect(array $classes): array
	{
		$reflections = [];
		foreach ($classes as $class) {
			if ($this->reflectionProvider->hasClass($class)) {
				$reflections[] = $this->reflectionProvider->getClass($class);
			}
		}

		return $reflections;
	}

}
