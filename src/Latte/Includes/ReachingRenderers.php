<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Cache\LatteTemplateValueExtension;
use OriPhpstan\Nette\Latte\Cache\TemplateNeighbourhood;
use OriPhpstan\Nette\Latte\Declarations\CommonClassAncestor;
use PHPStan\Analyser\DependencyTracker;
use function array_shift;
use function ltrim;
use function sort;
use const SORT_STRING;

/**
 * The renderers a template is rendered by, itself or through a template including it, with what each tag reaching
 * another template hands on: the variables naming the renderer, or the provider only.
 */
final class ReachingRenderers
{

	private FactoryProvidedVars $factoryProvidedVars;

	private ContextResolver $contexts;

	private TemplateNeighbourhood $neighbourhood;

	private OrphanTemplates $orphans;

	/** @var array<string, array<string, list<string>|null>> template => variable naming the renderer => classes */
	private array $named = [];

	public function __construct(
		FactoryProvidedVars $factoryProvidedVars,
		ContextResolver $contexts,
		TemplateNeighbourhood $neighbourhood,
		OrphanTemplates $orphans
	)
	{
		$this->factoryProvidedVars = $factoryProvidedVars;
		$this->contexts = $contexts;
		$this->neighbourhood = $neighbourhood;
		$this->orphans = $orphans;
	}

	/**
	 * The classes whose object the variable naming the renderer (`$control`, `$presenter`) is.
	 *
	 * @return list<string> empty where a way reaching the template gives it another value
	 */
	public function ofVariable(string $template, string $variable): array
	{
		// A context cut at an include cycle is resolved anew on every ask.
		$this->named[$template] ??= $this->contexts->outgoingContextFor($template)->getRenderers();

		return $this->named[$template][$variable] ?? [];
	}

	/**
	 * The classes rendering the template through Nette's template factory, whose object is the provider `{link}` links
	 * with: every tag reaching another template hands it on, whatever variables it hands on.
	 *
	 * @return list<string>
	 */
	public function ofProvider(string $template): array
	{
		$classes = [];
		$reaching = $this->neighbourhood->ancestors($template);
		$reaching[] = $template;
		foreach ($reaching as $rendered) {
			foreach ($this->factoryProvidedVars->factoryRendererClassesFor($rendered) as $class) {
				$classes[$class] = $class;
			}
		}

		sort($classes, SORT_STRING);

		return $classes;
	}

	/**
	 * Which of the renderers certainly are the control of the provider.
	 *
	 * @param list<string> $renderers
	 * @return list<string> empty where one may create its template for another control
	 */
	public function certainControls(array $renderers): array
	{
		$classes = [];
		foreach ($renderers as $class) {
			$control = $this->factoryProvidedVars->templateControlOf($class);
			if ($control === PhpRenderFacts::CONTROL_SELF) {
				$classes[] = $class;
			} elseif ($control !== PhpRenderFacts::CONTROL_NONE) {
				return [];
			}
		}

		return $classes;
	}

	/**
	 * The classes of the records of the templates including this one whose control `{form x}` reads here.
	 *
	 * @return array{certain: list<string>, unknown: list<string>} `unknown`: a class that may create its template for another control
	 */
	public function includingRenderers(string $template): array
	{
		$certain = [];
		$unknown = [];
		foreach ($this->neighbourhood->renderingRecordsReaching($template) as $record) {
			if ($record['template'] === $template) {
				continue;
			}

			$control = $this->factoryProvidedVars->templateControlOf($record['class']);
			if ($control === PhpRenderFacts::CONTROL_SELF) {
				$certain[$record['class']] = $record['class'];
			} elseif ($control !== PhpRenderFacts::CONTROL_NONE) {
				$unknown[$record['class']] = $record['class'];
			}
		}

		sort($certain, SORT_STRING);
		sort($unknown, SORT_STRING);

		return ['certain' => $certain, 'unknown' => $unknown];
	}

	/**
	 * Whether the template, reached by no known renderer, may be rendered by one.
	 */
	public function mayHaveUnknownRenderer(string $template, DependencyTracker $scope): bool
	{
		$scope->trackValueDependency(
			LatteTemplateValueExtension::class,
			LatteTemplateValueExtension::orphanKey($template),
		);

		return !$this->orphans->isCertain($template);
	}

	/**
	 * The templates reaching this one, or itself, of which no renderer is known, though something may render them.
	 *
	 * @return list<string>
	 */
	public function rootsWithoutRenderer(string $template, DependencyTracker $scope): array
	{
		$roots = [];
		foreach ($this->neighbourhood->rootsWithoutRenderer($template) as $root) {
			if ($this->mayHaveUnknownRenderer($root, $scope)) {
				$roots[] = $root;
			}
		}

		return $roots;
	}

	/**
	 * The deepest common class of the classes.
	 *
	 * @param list<string> $classes
	 */
	public static function commonClass(array $classes): string
	{
		$common = array_shift($classes) ?? '';
		foreach ($classes as $class) {
			$common = CommonClassAncestor::of($common, $class);
		}

		return ltrim($common, '\\');
	}

}
