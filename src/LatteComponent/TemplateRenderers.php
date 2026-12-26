<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\ReachingRenderers;
use OriPhpstan\Trace\Support\PackageType;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;

/**
 * The classes rendering a template, itself or through one including it, one per renderer; an abstract class only in an
 * open project, where a renderer extending another renderer of the template is read as that one.
 */
final class TemplateRenderers
{

	private ReachingRenderers $reaching;

	private LatteUniverse $universe;

	private ReflectionProvider $reflectionProvider;

	private bool $closed;

	/** @var array<string, list<string>> */
	private array $linking = [];

	/** @var array<string, list<string>> */
	private array $possiblyLinking = [];

	/** @var array<string, array<string, list<string>>> template => variable => classes */
	private array $ofVariable = [];

	public function __construct(
		ReachingRenderers $reaching,
		LatteUniverse $universe,
		ReflectionProvider $reflectionProvider,
		PackageType $packageType
	)
	{
		$this->reaching = $reaching;
		$this->universe = $universe;
		$this->reflectionProvider = $reflectionProvider;
		$this->closed = $packageType->get() === PackageType::PROJECT;
	}

	/**
	 * @return string the template's path relative to the project
	 */
	public function templateOf(Scope $scope): string
	{
		return $this->universe->relativePath($scope->getFile());
	}

	/**
	 * The classes whose object the variable naming the renderer (`$control`, `$presenter`) is.
	 *
	 * @return list<string> empty where a way reaching the template gives it another value
	 */
	public function classesOf(Scope $scope, string $variable): array
	{
		$template = $this->templateOf($scope);

		return $this->ofVariable[$template][$variable] ??= $this->concrete(
			$this->reaching->ofVariable($template, $variable),
		);
	}

	/**
	 * The classes whose object `{link}` links with, whatever variables the template gets.
	 *
	 * @return list<string>
	 */
	public function linkingClassesOf(Scope $scope): array
	{
		$template = $this->templateOf($scope);

		return $this->linking[$template] ??= $this->concrete($this->reaching->ofProvider($template));
	}

	/**
	 * The other linking classes: a tag whose target is computed may reach the template from what they render.
	 *
	 * @return list<string>
	 */
	public function possiblyLinkingClassesOf(Scope $scope): array
	{
		$template = $this->templateOf($scope);

		return $this->possiblyLinking[$template] ??= $this->concrete($this->reaching->possiblyOfProvider($template));
	}

	/**
	 * The linking classes whose object certainly is the control `{control}` reads, the possible ones without any other.
	 *
	 * @return list<string> empty where a renderer may create its template for another control
	 */
	public function controlClassesOf(Scope $scope): array
	{
		$linking = $this->linkingClassesOf($scope);

		return $this->reaching->certainControls($linking === [] ? $this->possiblyLinkingClassesOf($scope) : $linking);
	}

	/**
	 * Whether only a tag computing its target may render the template.
	 */
	public function isPossible(Scope $scope): bool
	{
		return $this->reaching->isPossible($this->templateOf($scope));
	}

	/**
	 * The templates reaching this one of which no renderer is known, though something may render them.
	 *
	 * @param Scope&DependencyTracker $scope
	 * @return list<string>
	 */
	public function rootsWithoutRenderer(Scope $scope): array
	{
		return $this->reaching->rootsWithoutRenderer($this->templateOf($scope), $scope);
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
