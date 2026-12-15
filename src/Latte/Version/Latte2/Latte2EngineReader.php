<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte2;

use Closure;
use Latte\Engine;
use Latte\Macro;
use Latte\Runtime\FilterExecutor;
use OriPhpstan\Nette\Latte\Customs\FilterLoaderProbe;
use OriPhpstan\Nette\Latte\Customs\HarvestedCustoms;
use OriPhpstan\Nette\Latte\Customs\OriginalNameCollisionMap;
use OriPhpstan\Nette\Latte\Version\LatteEngineReader;
use ReflectionFunction;
use ReflectionProperty;
use stdClass;
use function array_keys;
use function assert;
use function end;
use function get_class;
use function get_object_vars;
use function is_callable;
use function is_string;
use function spl_object_id;
use function strtolower;

final class Latte2EngineReader implements LatteEngineReader
{

	public function read(Engine $engine): HarvestedCustoms
	{
		[$filters, $filterOriginalNames] = $this->readFilters($engine);
		[$functions, $functionOriginalNames] = $this->readFunctions($engine);

		foreach ($engine->onCompile as $callback) {
			$callback($engine);
		}

		$macrosByName = $engine->getCompiler()->getMacros();

		return (new HarvestedCustoms(
			$filters,
			$functions,
			$this->macroSets($macrosByName),
			$this->macroClassesByName($macrosByName),
			$filterOriginalNames,
			$functionOriginalNames,
		))->withFilterLoaders($this->filterLoaders($engine))->withEngineSettings(self::engineSettings($engine));
	}

	/**
	 * @return array<string, string>
	 */
	private static function engineSettings(Engine $engine): array
	{
		$property = new ReflectionProperty(Engine::class, 'contentType');
		$property->setAccessible(true);
		$contentType = $property->getValue($engine);

		return [
			'contentType' => is_string($contentType) ? $contentType : Engine::CONTENT_HTML,
			'syntax' => $engine->getParser()->defaultSyntax,
		];
	}

	/**
	 * Reads the filter loaders, the dynamic filters Engine::addFilterLoader() wraps a loader in, asked in _dynamic
	 * order with the name as written; a bare addFilter(null, ...) dynamic filter is no loader and is skipped.
	 */
	private function filterLoaders(Engine $engine): ?FilterLoaderProbe
	{
		$property = new ReflectionProperty(Engine::class, 'filters');
		$property->setAccessible(true);

		$executor = $property->getValue($engine);
		assert($executor instanceof FilterExecutor);

		$dynamicProperty = new ReflectionProperty($executor, '_dynamic');
		$dynamicProperty->setAccessible(true);

		/** @var list<callable(mixed...): mixed> $dynamic */
		$dynamic = $dynamicProperty->getValue($executor);

		$loaders = [];
		foreach ($dynamic as $filter) {
			$loader = self::wrappedLoader($filter);
			if ($loader !== null) {
				$loaders[] = $loader;
			}
		}

		if ($loaders === []) {
			return null;
		}

		return new FilterLoaderProbe(
			static function (string $name) use ($loaders) {
				foreach ($loaders as $loader) {
					$filter = $loader($name);
					if ((bool) $filter) {
						return $filter;
					}
				}

				return null;
			},
			true,
		);
	}

	/**
	 * @param callable(mixed...): mixed $filter
	 * @return (callable(string): mixed)|null
	 */
	private static function wrappedLoader(callable $filter): ?callable
	{
		if (!$filter instanceof Closure) {
			return null;
		}

		$function = new ReflectionFunction($filter);
		$scope = $function->getClosureScopeClass();
		$loader = $function->getStaticVariables()['callback'] ?? null;

		return $scope !== null && $scope->getName() === Engine::class && is_callable($loader) ? $loader : null;
	}

	/**
	 * @param array<string, array<Macro>> $macrosByName
	 * @return array<string, class-string> macro name => class of the macro Compiler::expandMacro() dispatches to, the
	 *     last registered
	 */
	private function macroClassesByName(array $macrosByName): array
	{
		$classesByName = [];
		foreach ($macrosByName as $name => $macros) {
			$winner = end($macros);
			if ($winner === false) {
				continue; // @codeCoverageIgnore Compiler::addMacro() lists a name with its macro
			}

			$classesByName[$name] = get_class($winner);
		}

		return $classesByName;
	}

	/**
	 * @return array{array<string, callable(mixed...): mixed>, array<string, string>}
	 */
	private function readFilters(Engine $engine): array
	{
		// Engine::getFilters() returns names, not callables; FilterExecutor::__get() resolves the callable.
		$names = $engine->getFilters();

		$property = new ReflectionProperty(Engine::class, 'filters');
		$property->setAccessible(true);

		$executor = $property->getValue($engine);
		assert($executor instanceof FilterExecutor);

		$filters = [];
		foreach (array_keys($names) as $name) {
			$filters[$name] = $executor->$name;
		}

		// $_origNames is [registered spelling => lowercase], one entry per spelling passed to FilterExecutor::add().
		return [$filters, OriginalNameCollisionMap::build($executor->_origNames)];
	}

	/**
	 * @return array{array<string, callable(mixed...): mixed>, array<string, string>}
	 */
	private function readFunctions(Engine $engine): array
	{
		$property = new ReflectionProperty(Engine::class, 'functions');
		$property->setAccessible(true);

		$functions = $property->getValue($engine);
		assert($functions instanceof stdClass);

		/** @var array<string, callable(mixed...): mixed> $vars */
		$vars = get_object_vars($functions);

		// The property names are the registered spellings.
		$origToLower = [];
		foreach (array_keys($vars) as $name) {
			$origToLower[$name] = strtolower($name);
		}

		return [$vars, OriginalNameCollisionMap::build($origToLower)];
	}

	/**
	 * @param array<array<Macro>> $macrosByName
	 * @return list<object>
	 */
	private function macroSets(array $macrosByName): array
	{
		$seen = [];
		$sets = [];

		foreach ($macrosByName as $macros) {
			foreach ($macros as $macro) {
				$id = spl_object_id($macro);

				if (isset($seen[$id])) {
					continue;
				}

				$seen[$id] = true;
				$sets[] = $macro;
			}
		}

		return $sets;
	}

}
