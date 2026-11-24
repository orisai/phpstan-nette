<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Latte\Includes\FactoryProvidedVars;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;

// The classes a template's renderer variable is, one per renderer: `$control` is each renderer handing itself to the
// template factory, `$presenter` each such renderer that is a presenter (FactoryProvidedVars). An abstract class is
// never the object rendering: its concrete subclasses are renderers of their own.
final class TemplateRenderers
{

	private FactoryProvidedVars $factoryProvidedVars;

	private LatteUniverse $universe;

	private ReflectionProvider $reflectionProvider;

	public function __construct(
		FactoryProvidedVars $factoryProvidedVars,
		LatteUniverse $universe,
		ReflectionProvider $reflectionProvider
	)
	{
		$this->factoryProvidedVars = $factoryProvidedVars;
		$this->universe = $universe;
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * @return list<string>
	 */
	public function classesOf(Scope $scope, string $variable): array
	{
		$classes = [];
		$path = $this->universe->relativePath($scope->getFile());
		foreach ($this->factoryProvidedVars->rendererClassesFor($path, $variable) as $class) {
			if (
				$this->reflectionProvider->hasClass($class)
				&& !$this->reflectionProvider->getClass($class)->isAbstract()
			) {
				$classes[] = $class;
			}
		}

		return $classes;
	}

}
