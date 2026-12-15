<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use LogicException;
use OriPhpstan\Nette\Latte\Customs\HarvestedCustoms;
use OriPhpstan\Nette\Latte\Customs\TemplateTypeCustoms;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\Version\DefaultCallables;
use PhpParser\Node\Expr\Closure as ClosureExpr;
use Throwable;
use function array_key_first;
use function ksort;
use function strtolower;

final class FunctionTable
{

	use CallableTargetResolution;

	/** @var array<string, array{string, string, bool}> */
	private array $table = [];

	/** @var array<string, true> */
	private array $instanceDispatch = [];

	/** @var array<string, true> */
	private array $templateAware = [];

	/** @var array<string, array<string, true>> */
	private array $spellings = [];

	private bool $caseSensitive;

	public function __construct(
		DefaultCallables $defaults,
		?HarvestedCustoms $harvested = null,
		bool $caseSensitive = false
	)
	{
		$this->caseSensitive = $caseSensitive;
		foreach ($defaults->getFunctions() as $name => $callable) {
			$this->register($name, $callable, $defaults);
		}

		$harvested ??= HarvestedCustoms::empty();
		foreach ($harvested->getFunctions() as $name => $callable) {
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
	 * Whether the function is a harvested Latte 3 one whose first parameter is typed `Latte\Runtime\Template`: the
	 * compiled call's leading $this is its real first argument.
	 */
	public function receivesTemplate(string $lowerName): bool
	{
		return isset($this->templateAware[$lowerName]);
	}

	/**
	 * Resolves a function by the template's {templateType} customs, the functions registered at render time and the
	 * table; case-sensitive names match as written.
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
			$scoped = $templateTypeCustoms->functionsFor($templateTypeClass)[$lowerName] ?? null;
			if ($scoped !== null && ($exact === null || $scoped[1] === $exact)) {
				return [$scoped[0], $scoped[1], $scoped[2], true, $scoped[3], null];
			}
		}

		$registered = $renderTime !== null ? $renderTime->resolve($writtenName ?? $lowerName) : null;
		if ($registered !== null) {
			return [$registered[0], $registered[1], false, false, $registered[3], $registered[4]];
		}

		$base = $this->resolve($lowerName);

		return $base === null || ($exact !== null && !isset($this->spellings[$lowerName][$exact]))
			? null
			: [$base[0], $base[1], $base[2], false, !isset($this->instanceDispatch[$lowerName]), null];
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
			$scoped = $templateTypeCustoms->functionsFor($templateTypeClass)[$lowerName] ?? null;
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
	 * @param callable(mixed...): mixed $callable
	 */
	private function register(string $name, callable $callable, DefaultCallables $defaults): void
	{
		$key = strtolower($name);
		$this->spellings[$key][$name] = true;
		if (isset($this->table[$key])) {
			return; // @codeCoverageIgnore the engine's default functions differ in lowercase
		}

		$target = $this->resolveDefaultTarget($callable) ?? $this->fallbackTarget($name, $defaults);
		[$class, $method, $isStatic] = $target;
		$this->table[$key] = [$class, $method, $this->isContentAware($class, $method)];
		if (!$isStatic) {
			$this->instanceDispatch[$key] = true; // @codeCoverageIgnore no engine's default function is an instance method
		}
	}

	/**
	 * @return array{string, string, bool}
	 */
	private function fallbackTarget(string $name, DefaultCallables $defaults): array
	{
		$fallback = $defaults->functionFallback(strtolower($name));
		if ($fallback === null) {
			// @codeCoverageIgnoreStart every closure-backed default function has a mapping
			throw new LogicException("FunctionTable has no static-callable mapping for default function '$name'.");
			// @codeCoverageIgnoreEnd
		}

		return [$fallback[0], $fallback[1], true];
	}

	/**
	 * Registers a harvested function; a callable without a declaration to reference is known but untyped
	 * (Helpers::untypedFunction()), and a stock function of the same lowercase name wins.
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
				$this->table[$key] = [Helpers::class, 'untypedFunction', false];

				return;
			}

			[$class, $method, $isStatic] = $target;
			$isContentAware = $this->isContentAware($class, $method);
			$isTemplateAware = $extensionHarvest && $this->isTemplateAware($class, $method);
		} catch (Throwable $e) {
			$this->table[$key] = [Helpers::class, 'untypedFunction', false];

			return;
		}

		$this->table[$key] = [$class, $method, $isContentAware];
		if (!$isStatic) {
			$this->instanceDispatch[$key] = true;
		}

		if ($isTemplateAware) {
			$this->templateAware[$key] = true;
		}
	}

}
