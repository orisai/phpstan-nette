<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Latte\Includes\FactoryProvidedVars;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Trace\Support\PackageType;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;

// The classes a template's renderer variable is, one per renderer: `$control` is each renderer handing itself to the
// template factory, `$presenter` each such renderer that is a presenter (FactoryProvidedVars). In a closed project an
// abstract class is never the object rendering: its concrete subclasses are renderers of their own. In an open one a
// renderer extending another renderer of the template is that renderer's subclass, read as the parent reads
// (design-rulings.md, "We follow calls to prove them"): the parent, abstract or not, stands for every subclass.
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
		$renderers = [];
		$path = $this->universe->relativePath($scope->getFile());
		foreach ($this->factoryProvidedVars->rendererClassesFor($path, $variable) as $class) {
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
