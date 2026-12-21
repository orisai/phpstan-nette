<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Latte\Includes\FactoryProvidedVars;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Trace\Support\PackageType;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;

/**
 * The classes a template's renderer variable (`$control`, `$presenter`) is, one per renderer; an abstract class only
 * in an open project, where a renderer extending another renderer of the template is read as that one.
 */
final class TemplateRenderers
{

	private FactoryProvidedVars $factoryProvidedVars;

	private LatteUniverse $universe;

	private ReflectionProvider $reflectionProvider;

	private bool $closed;

	public function __construct(
		FactoryProvidedVars $factoryProvidedVars,
		LatteUniverse $universe,
		ReflectionProvider $reflectionProvider,
		PackageType $packageType
	)
	{
		$this->factoryProvidedVars = $factoryProvidedVars;
		$this->universe = $universe;
		$this->reflectionProvider = $reflectionProvider;
		$this->closed = $packageType->get() === PackageType::PROJECT;
	}

	/**
	 * @return list<string>
	 */
	public function classesOf(Scope $scope, string $variable): array
	{
		$path = $this->universe->relativePath($scope->getFile());

		return $this->concrete($this->factoryProvidedVars->rendererClassesFor($path, $variable));
	}

	/**
	 * The classes rendering the template through Nette's template factory, whose object Latte's `{link}` links with,
	 * whatever variables the template class declares.
	 *
	 * @return list<string>
	 */
	public function linkingClassesOf(Scope $scope): array
	{
		$path = $this->universe->relativePath($scope->getFile());

		return $this->concrete($this->factoryProvidedVars->factoryRendererClassesFor($path));
	}

	/**
	 * @param list<string> $classNames
	 * @return list<string>
	 */
	private function concrete(array $classNames): array
	{
		$renderers = [];
		foreach ($classNames as $class) {
			if ($this->reflectionProvider->hasClass($class)) {
				$renderers[$class] = $this->reflectionProvider->getClass($class);
			}
		}

		$classes = [];
		foreach ($renderers as $class => $reflection) {
			if ($this->closed ? $reflection->isAbstract() : self::extendsAnother($reflection, $renderers)) {
				continue;
			}

			$classes[] = $class;
		}

		return $classes;
	}

	/**
	 * @param array<string, ClassReflection> $renderers
	 */
	private static function extendsAnother(ClassReflection $class, array $renderers): bool
	{
		foreach ($renderers as $other) {
			if ($class->isSubclassOfClass($other)) {
				return true;
			}
		}

		return false;
	}

}
