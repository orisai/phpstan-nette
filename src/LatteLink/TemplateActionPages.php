<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteLink;

use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Link\Target\ActionPages;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use function is_file;
use function strncmp;

/**
 * The page of an action without its methods: the template formatTemplateFiles() lists for it, else what the traced
 * lifecycle of the action renders.
 */
final class TemplateActionPages implements ActionPages
{

	/** The methods of Presenter whose override may run an action other than Nette does. */
	private const RUNNING = [
		'run',
		'tryCall',
		'sendTemplate',
		'completeTemplate',
		'findTemplateFile',
		'formatActionMethod',
		'formatRenderMethod',
	];

	private ReflectionProvider $reflectionProvider;

	private DiscoveryResolver $discovery;

	private RenderFactsAssembler $walk;

	public function __construct(
		ReflectionProvider $reflectionProvider,
		DiscoveryResolver $discovery,
		RenderFactsAssembler $walk
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->discovery = $discovery;
		$this->walk = $walk;
	}

	public function hasPage(ClassReflection $presenter, string $name, string $action, Scope $scope): ?bool
	{
		$scope->trackValueDependency(
			ActionPageValueExtension::class,
			ActionPageValueExtension::key($presenter->getName(), $name, $action),
		);

		return $this->answer($presenter->getName(), $name, $action);
	}

	/**
	 * @return bool|null null where it cannot be told
	 */
	public function answer(string $className, string $name, string $action): ?bool
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return null;
		}

		$class = $this->reflectionProvider->getClass($className);
		if (!$class->is(Presenter::class) || $class->isAbstract()) {
			return null;
		}

		$native = $class->getNativeReflection();
		foreach (self::RUNNING as $method) {
			if (
				$native->hasMethod($method)
				&& strncmp($native->getMethod($method)->getDeclaringClass()->getName(), 'Nette\\', 6) !== 0
			) {
				return null;
			}
		}

		$files = $this->discovery->viewTemplates($class, $name, $action);
		if ($files === null) {
			return null;
		}

		foreach ($files as $file) {
			if (is_file($file)) {
				return true;
			}
		}

		foreach ($this->walk->actionEnds($class, $action) ?? [] as $end) {
			if ($end['failed']) {
				continue;
			}

			foreach ($end['renders'] as $render) {
				if ($render['own'] && $render['conventional'] && $render['view'] === $action) {
					return false;
				}
			}
		}

		return null;
	}

}
