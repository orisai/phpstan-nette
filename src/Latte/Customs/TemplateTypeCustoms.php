<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Customs;

use Latte\Attributes\TemplateFilter;
use Latte\Attributes\TemplateFunction;
use Latte\Runtime\FilterInfo;
use OriPhpstan\Nette\Latte\Version\LatteVersionAdapterFactory;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use OriPhpstan\Nette\Support\ReflectedClasses;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionMethod;
use PHPStan\Php\PhpVersion;
use ReflectionMethod as CoreReflectionMethod;
use ReflectionNamedType;
use function strpos;
use function strtolower;

/**
 * The filters and functions Latte registers at render time from the public methods of a `{templateType}` class,
 * by its attributes or (before Latte 3.1) its docblock tags, as the installed Latte line does.
 */
final class TemplateTypeCustoms
{

	private const FILTER_ATTRIBUTE_CLASS = TemplateFilter::class;

	private const FUNCTION_ATTRIBUTE_CLASS = TemplateFunction::class;

	private PhpVersion $phpVersion;

	private LatteVersionAdapterFactory $adapterFactory;

	/** @var array<string, array{filters: array<string, array{string, string, bool, bool}>, functions: array<string, array{string, string, bool, bool}>}> */
	private array $cache = [];

	public function __construct(PhpVersion $phpVersion, LatteVersionAdapterFactory $adapterFactory)
	{
		$this->phpVersion = $phpVersion;
		$this->adapterFactory = $adapterFactory;
	}

	/**
	 * @return array<string, array{string, string, bool, bool}> lowercase name => [declaring class, method,
	 *   content-aware, static]
	 */
	public function filtersFor(?string $templateTypeClass): array
	{
		return $templateTypeClass === null ? [] : $this->resolve($templateTypeClass)['filters'];
	}

	/**
	 * @return array<string, array{string, string, bool, bool}> lowercase name => [declaring class, method,
	 *   content-aware, static]
	 */
	public function functionsFor(?string $templateTypeClass): array
	{
		return $templateTypeClass === null ? [] : $this->resolve($templateTypeClass)['functions'];
	}

	/**
	 * @return array{filters: array<string, array{string, string, bool, bool}>, functions: array<string, array{string, string, bool, bool}>}
	 */
	private function resolve(string $templateTypeClass): array
	{
		if (isset($this->cache[$templateTypeClass])) {
			return $this->cache[$templateTypeClass];
		}

		$empty = ['filters' => [], 'functions' => []];

		$reflection = ReflectedClasses::find($templateTypeClass);
		if ($reflection === null || $reflection->isInterface() || $reflection->isTrait()) {
			return $this->cache[$templateTypeClass] = $empty;
		}

		$filters = [];
		$functions = [];

		$latteLine = $this->adapterFactory->family()->latteLine;
		$readsDocTags = $latteLine !== ShapeFamily::LATTE_31;
		$readsAttributes = $latteLine !== ShapeFamily::LATTE_2 || $this->phpVersion->getVersionId() >= 80000;

		foreach ($reflection->getNativeReflection()->getMethods(CoreReflectionMethod::IS_PUBLIC) as $method) {
			$doc = (string) $method->getDocComment();
			$isFilterDoc = $readsDocTags && strpos($doc, '@filter') !== false;
			$isFunctionDoc = $readsDocTags && strpos($doc, '@function') !== false;

			$isFilterAttr = $readsAttributes && $method->getAttributes(self::FILTER_ATTRIBUTE_CLASS) !== [];
			$isFunctionAttr = $readsAttributes && $method->getAttributes(self::FUNCTION_ATTRIBUTE_CLASS) !== [];

			if (!$isFilterDoc && !$isFilterAttr && !$isFunctionDoc && !$isFunctionAttr) {
				continue;
			}

			$name = $method->getName();
			$entry = [
				$method->getDeclaringClass()->getName(),
				$name,
				self::takesFilterInfo($method),
				$method->isStatic(),
			];
			$key = strtolower($name);

			if ($isFilterDoc || $isFilterAttr) {
				$filters[$key] = $entry;
			}

			if ($isFunctionDoc || $isFunctionAttr) {
				$functions[$key] = $entry;
			}
		}

		return $this->cache[$templateTypeClass] = ['filters' => $filters, 'functions' => $functions];
	}

	private static function takesFilterInfo(ReflectionMethod $method): bool
	{
		$parameter = $method->getParameters()[0] ?? null;
		$type = $parameter !== null ? $parameter->getType() : null;

		return $type instanceof ReflectionNamedType && $type->getName() === FilterInfo::class;
	}

}
