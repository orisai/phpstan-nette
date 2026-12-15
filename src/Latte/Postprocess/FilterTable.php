<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use LogicException;
use OriPhpstan\Nette\Latte\Customs\FilterLoaderProbe;
use OriPhpstan\Nette\Latte\Customs\HarvestedCustoms;
use OriPhpstan\Nette\Latte\Customs\TemplateTypeCustoms;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\Version\DefaultCallables;
use PhpParser\Node\Expr\Closure as ClosureExpr;
use Throwable;
use function array_key_exists;
use function array_key_first;
use function ksort;
use function strtolower;

final class FilterTable
{

	use CallableTargetResolution;

	/** @var array<string, array{string, string, bool}> */
	private array $table = [];

	/** @var array<string, array<string, true>> */
	private array $spellings = [];

	private bool $caseSensitive;

	/** @var array<string, true> */
	private array $instanceDispatch = [];

	private ?FilterLoaderProbe $filterLoaders;

	private ?string $unaskedFilterLoaders;

	/** @var array<string, array{string, string, bool, bool}|null> */
	private array $loaderEntries = [];

	/**
	 * Registers the bridge filters first, |translate and |modifyDate the runtime bridges register as closures and
	 * |slice redirected to a typed helper, then the stock and the harvested filters.
	 *
	 * @param bool $caseSensitive whether filter names resolve case-sensitively (Latte 3)
	 */
	public function __construct(
		DefaultCallables $defaults,
		?HarvestedCustoms $harvested = null,
		bool $caseSensitive = false
	)
	{
		$this->caseSensitive = $caseSensitive;
		foreach (['translate', 'modifyDate', 'slice'] as $bridged) {
			$this->table[strtolower($bridged)] = [Helpers::class, $bridged, false];
			$this->spellings[strtolower($bridged)][$bridged] = true;
		}

		foreach ($defaults->getFilters() as $name => $callable) {
			$this->register($name, $callable, $defaults);
		}

		$harvested ??= HarvestedCustoms::empty();
		$this->filterLoaders = $harvested->getFilterLoaders();
		$this->unaskedFilterLoaders = $harvested->getUnaskedFilterLoaders();
		foreach ($harvested->getFilters() as $name => $callable) {
			$this->registerHarvested($name, $callable, $harvested->isExtensionHarvest());
		}

		ksort($this->table);
	}

	/**
	 * @return array{string, string, bool}|null
	 */
	public function resolve(string $lowerName): ?array
	{
		return $this->table[$lowerName] ?? null;
	}

	/**
	 * Resolves a filter by the template's {templateType} customs, the filters registered at render time, the table and
	 * the harvested engine's filter loaders, asked with the name as written; case-sensitive names match as written.
	 *
	 * @return array{string, string, bool, bool, bool, ClosureExpr|null}|null class, method, content-aware,
	 *     per-template, static, the closure standing in for a callable no template can reference
	 */
	public function resolveForTemplate(
		string $lowerName,
		?string $templateTypeClass,
		?TemplateTypeCustoms $templateTypeCustoms,
		?string $writtenName = null,
		?RenderTimeCallableSet $renderTime = null
	): ?array
	{
		$exact = $this->caseSensitive ? $writtenName : null;
		if ($templateTypeClass !== null && $templateTypeCustoms !== null) {
			$scoped = $templateTypeCustoms->filtersFor($templateTypeClass)[$lowerName] ?? null;
			if ($scoped !== null && ($exact === null || $scoped[1] === $exact)) {
				return [$scoped[0], $scoped[1], $scoped[2], true, $scoped[3], null];
			}
		}

		$registered = $renderTime !== null ? $renderTime->resolve($writtenName ?? $lowerName) : null;
		if ($registered !== null) {
			return [$registered[0], $registered[1], $registered[2], false, $registered[3], $registered[4]];
		}

		$base = $this->resolve($lowerName);
		if ($base !== null && ($exact === null || isset($this->spellings[$lowerName][$exact]))) {
			return [$base[0], $base[1], $base[2], false, !isset($this->instanceDispatch[$lowerName]), null];
		}

		$loaded = $this->resolveFromLoaders($writtenName ?? $lowerName);

		return $loaded === null ? null : [$loaded[0], $loaded[1], $loaded[2], false, $loaded[3], null];
	}

	public function getUnaskedFilterLoaders(): ?string
	{
		return $this->unaskedFilterLoaders;
	}

	/** The registered spelling a case-sensitive miss differs from only in case, if any. */
	public function registeredSpelling(
		string $writtenName,
		?string $templateTypeClass,
		?TemplateTypeCustoms $templateTypeCustoms,
		?RenderTimeCallableSet $renderTime = null
	): ?string
	{
		if (!$this->caseSensitive) {
			return null;
		}

		$lowerName = strtolower($writtenName);
		if ($templateTypeClass !== null && $templateTypeCustoms !== null) {
			$scoped = $templateTypeCustoms->filtersFor($templateTypeClass)[$lowerName] ?? null;
			if ($scoped !== null && $scoped[1] !== $writtenName) {
				return $scoped[1];
			}
		}

		$registered = $renderTime !== null ? $renderTime->registeredSpelling($writtenName) : null;
		if ($registered !== null) {
			return $registered;
		}

		$spellings = $this->spellings[$lowerName] ?? [];
		if (!isset($this->table[$lowerName]) || $spellings === [] || isset($spellings[$writtenName])) {
			return null;
		}

		return array_key_first($spellings);
	}

	/**
	 * @return array{string, string, bool, bool}|null
	 */
	private function resolveFromLoaders(string $writtenName): ?array
	{
		$filterLoaders = $this->filterLoaders;
		if ($filterLoaders === null) {
			return null;
		}

		if (!array_key_exists($writtenName, $this->loaderEntries)) {
			$callable = $filterLoaders->resolve($writtenName);
			$this->loaderEntries[$writtenName] = $callable !== null ? $this->loaderEntry($callable) : null;
		}

		return $this->loaderEntries[$writtenName];
	}

	/**
	 * @param callable(mixed...): mixed $callable
	 * @return array{string, string, bool, bool}
	 */
	private function loaderEntry(callable $callable): array
	{
		try {
			$target = $this->resolveDefaultTarget($callable);
			if ($target === null) {
				return [Helpers::class, 'untypedFilter', false, true];
			}

			[$class, $method, $isStatic] = $target;

			return [$class, $method, $this->isContentAware($class, $method), $isStatic];
		} catch (Throwable $e) {
			return [Helpers::class, 'untypedFilter', false, true];
		}
	}

	/**
	 * @param callable(mixed...): mixed $callable
	 */
	private function register(string $name, callable $callable, DefaultCallables $defaults): void
	{
		$key = strtolower($name);
		$this->spellings[$key][$name] = true;
		if (isset($this->table[$key])) {
			return;
		}

		[$class, $method, $isStatic] = $this->resolveTarget($name, $callable, $defaults);
		$this->table[$key] = [$class, $method, $this->isContentAware($class, $method)];
		if (!$isStatic) {
			$this->instanceDispatch[$key] = true;
		}
	}

	/**
	 * Registers a harvested filter; a callable without a declaration to reference, or one that cannot be reflected,
	 * is known but untyped (Helpers::untypedFilter()), and a stock filter of the same lowercase name wins.
	 *
	 * @param callable(mixed...): mixed $callable
	 */
	private function registerHarvested(string $name, callable $callable, bool $extensionHarvest): void
	{
		$key = strtolower($name);
		$this->spellings[$key][$name] = true;
		if (isset($this->table[$key])) {
			return;
		}

		try {
			$target = $this->resolveHarvestedTarget($callable, $extensionHarvest);
			if ($target === null) {
				$this->table[$key] = [Helpers::class, 'untypedFilter', false];

				return;
			}

			[$class, $method, $isStatic] = $target;
			$isContentAware = $this->isContentAware($class, $method);
		} catch (Throwable $e) {
			$this->table[$key] = [Helpers::class, 'untypedFilter', false];

			return;
		}

		$this->table[$key] = [$class, $method, $isContentAware];
		if (!$isStatic) {
			$this->instanceDispatch[$key] = true;
		}
	}

	/**
	 * @param callable(mixed...): mixed $callable
	 * @return array{string, string, bool}
	 */
	private function resolveTarget(string $name, callable $callable, DefaultCallables $defaults): array
	{
		$target = $this->resolveDefaultTarget($callable);
		if ($target !== null) {
			return $target;
		}

		$fallback = $defaults->filterFallback(strtolower($name));
		if ($fallback === null) {
			// @codeCoverageIgnoreStart every closure-backed default filter has a mapping
			throw new LogicException("FilterTable has no hardcoded mapping for closure-backed filter '$name'.");
			// @codeCoverageIgnoreEnd
		}

		return [$fallback[0], $fallback[1], true];
	}

}
