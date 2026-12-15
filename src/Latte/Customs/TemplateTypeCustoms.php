<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Customs;

use Latte\Attributes\TemplateFilter;
use Latte\Attributes\TemplateFunction;
use OriPhpstan\Nette\Latte\Postprocess\CallableTargetResolution;
use OriPhpstan\Nette\Latte\Version\LatteVersionAdapterFactory;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Trace\Support\RuntimeClasses;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Namespace_;
use PHPStan\Parser\Parser;
use PHPStan\Php\PhpVersion;
use ReflectionClass;
use ReflectionMethod;
use Throwable;
use function strpos;
use function strtolower;

/**
 * The filters and functions Latte registers at render time from the public methods of a `{templateType}` class,
 * by its attributes or (before Latte 3.1) its docblock tags, as the installed Latte line does.
 */
final class TemplateTypeCustoms
{

	use CallableTargetResolution;

	private const FILTER_ATTRIBUTE_CLASS = TemplateFilter::class;

	private const FUNCTION_ATTRIBUTE_CLASS = TemplateFunction::class;

	private PhpVersion $phpVersion;

	private Parser $phpParser;

	private LatteVersionAdapterFactory $adapterFactory;

	/** @var array<string, array<string, ClassMethod>> */
	private array $methodNodesByFile = [];

	/** @var array<string, array{filters: array<string, array{string, string, bool, bool}>, functions: array<string, array{string, string, bool, bool}>}> */
	private array $cache = [];

	public function __construct(PhpVersion $phpVersion, Parser $phpParser, LatteVersionAdapterFactory $adapterFactory)
	{
		$this->phpVersion = $phpVersion;
		$this->phpParser = $phpParser;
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

		if (!RuntimeClasses::isClass($templateTypeClass)) {
			return $this->cache[$templateTypeClass] = $empty;
		}

		$reflection = new ReflectionClass($templateTypeClass);

		$filters = [];
		$functions = [];

		$latteLine = $this->adapterFactory->family()->latteLine;
		$readsDocTags = $latteLine !== ShapeFamily::LATTE_31;
		$readsAttributes = $latteLine !== ShapeFamily::LATTE_2 || $this->phpVersion->getVersionId() >= 80000;

		foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			$doc = (string) $method->getDocComment();
			$isFilterDoc = $readsDocTags && strpos($doc, '@filter') !== false;
			$isFunctionDoc = $readsDocTags && strpos($doc, '@function') !== false;

			$isFilterAttr = false;
			$isFunctionAttr = false;
			if ($readsAttributes) {
				[$isFilterAttr, $isFunctionAttr] = $this->attributeFlags($method);
			}

			if (!$isFilterDoc && !$isFilterAttr && !$isFunctionDoc && !$isFunctionAttr) {
				continue;
			}

			$name = $method->getName();
			$declaringClass = $method->getDeclaringClass()->getName();
			$isContentAware = $this->isContentAware($declaringClass, $name);
			$entry = [$declaringClass, $name, $isContentAware, $method->isStatic()];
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

	/**
	 * @return array{bool, bool} has a filter attribute, has a function attribute
	 */
	private function attributeFlags(ReflectionMethod $method): array
	{
		// Read from the parsed source: ReflectionMethod::getAttributes() does not exist on PHP 7.4.
		$node = $this->findMethodNode($method);
		if ($node === null) {
			return [false, false];
		}

		$isFilter = false;
		$isFunction = false;

		foreach ($node->attrGroups as $attrGroup) {
			foreach ($attrGroup->attrs as $attr) {
				$attrName = $attr->name->toString();

				if ($attrName === self::FILTER_ATTRIBUTE_CLASS) {
					$isFilter = true;
				}

				if ($attrName === self::FUNCTION_ATTRIBUTE_CLASS) {
					$isFunction = true;
				}
			}
		}

		return [$isFilter, $isFunction];
	}

	private function findMethodNode(ReflectionMethod $method): ?ClassMethod
	{
		$file = $method->getDeclaringClass()->getFileName();
		if ($file === false) {
			return null;
		}

		if (!isset($this->methodNodesByFile[$file])) {
			$this->methodNodesByFile[$file] = $this->parseMethodNodes($file, $method->getDeclaringClass()->getName());
		}

		return $this->methodNodesByFile[$file][$method->getName()] ?? null;
	}

	/**
	 * @return array<string, ClassMethod>
	 */
	private function parseMethodNodes(string $file, string $className): array
	{
		try {
			$stmts = $this->phpParser->parseFile($file);
		} catch (Throwable $e) { // @codeCoverageIgnoreStart the file declares a loaded class, so it parses
			return [];
		} // @codeCoverageIgnoreEnd

		$class = $this->findClassNode($stmts, $className);
		if ($class === null) {
			return [];
		}

		$methods = [];
		foreach ($class->stmts as $stmt) {
			if ($stmt instanceof ClassMethod) {
				$methods[$stmt->name->toString()] = $stmt;
			}
		}

		return $methods;
	}

	/**
	 * @param array<Stmt> $stmts
	 */
	private function findClassNode(array $stmts, string $className): ?Class_
	{
		foreach ($stmts as $stmt) {
			if (
				$stmt instanceof Class_
				&& DeclaredNames::ofClass($stmt) === $className
			) {
				return $stmt;
			}

			if ($stmt instanceof Namespace_) {
				$found = $this->findClassNode($stmt->stmts, $className);
				if ($found !== null) {
					return $found;
				}
			}
		}

		return null;
	}

}
