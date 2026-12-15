<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte3;

use Closure;
use Latte\Engine;
use Latte\Essential\TranslatorExtension;
use Latte\Extension;
use Latte\Runtime\FilterExecutor;
use LogicException;
use Nette\Bridges\ApplicationLatte\UIExtension;
use OriPhpstan\Nette\Latte\Customs\FilterLoaderProbe;
use OriPhpstan\Nette\Latte\Customs\HarvestedCustoms;
use OriPhpstan\Nette\Latte\Customs\OriginalNameCollisionMap;
use OriPhpstan\Nette\Latte\Version\LatteEngineReader;
use OriPhpstan\Nette\Support\NetteInstalledVersions;
use ReflectionFunction;
use ReflectionProperty;
use stdClass;
use function array_keys;
use function get_class;
use function get_debug_type;
use function is_callable;
use function is_string;
use function strpos;
use function strtolower;
use function version_compare;

/**
 * Reads what Engine::parse() would use: the extensions in registration order, the static filters, functions and
 * providers, and the features; filter loaders are asked per name, Latte 3 has no function loaders.
 */
final class Latte3EngineReader implements LatteEngineReader
{

	public static function create(): self
	{
		return new self();
	}

	public function read(Engine $engine): HarvestedCustoms
	{
		$extensions = self::withRuntimeExtensions($engine->getExtensions());
		$filters = $engine->getFilters();
		$functions = $engine->getFunctions();

		$providerTypes = [];
		foreach ($engine->getProviders() as $name => $provider) {
			$providerTypes[$name] = get_debug_type($provider);
		}

		return HarvestedCustoms::fromExtensions(
			$filters,
			$functions,
			$extensions,
			self::tagClassesByName($extensions),
			OriginalNameCollisionMap::build(self::origToLower($filters)),
			OriginalNameCollisionMap::build(self::origToLower($functions)),
			self::features($engine),
			$providerTypes,
		)->withFilterLoaders(self::filterLoaders($engine))->withEngineSettings(self::engineSettings($engine));
	}

	/**
	 * @return array<string, string>
	 */
	private static function engineSettings(Engine $engine): array
	{
		$settings = [];
		foreach (['contentType', 'syntax'] as $name) {
			$value = self::privateValue(Engine::class, $name, $engine);
			if (is_string($value)) {
				$settings[$name] = $value;
			}
		}

		return $settings;
	}

	/**
	 * Asks the filter loaders as FilterExecutor::__get() does, reading the answer back from _static, as __get() hands
	 * out a FilterInfo-aware filter wrapped.
	 */
	private static function filterLoaders(Engine $engine): ?FilterLoaderProbe
	{
		$executor = self::privateValue(Engine::class, 'filters', $engine);
		if (!$executor instanceof FilterExecutor) {
			return null; // @codeCoverageIgnore Engine::$filters is a FilterExecutor
		}

		if (self::privateValue(FilterExecutor::class, '_dynamic', $executor) === []) {
			return null;
		}

		return new FilterLoaderProbe(
			static function (string $name) use ($executor) {
				try {
					$executor->__get($name);
				} catch (LogicException $e) {
					return null;
				}

				/** @var array<string, array{callable, bool|null}> $static */
				$static = self::privateValue(FilterExecutor::class, '_static', $executor);

				return $static[$name][0] ?? null;
			},
			false,
		);
	}

	/**
	 * @param class-string $class
	 * @return mixed
	 */
	private static function privateValue(string $class, string $name, object $object)
	{
		$property = new ReflectionProperty($class, $name);
		$property->setAccessible(true);

		return $property->getValue($object);
	}

	/**
	 * The extensions plus those nette/application adds only at render time: UIExtension by TemplateFactory up to
	 * nette/application 3.2, TranslatorExtension by Template::setTranslator().
	 *
	 * @param array<Extension> $registered
	 * @return list<Extension>
	 */
	private static function withRuntimeExtensions(array $registered): array
	{
		$extensions = [];
		$hasUi = false;
		$hasTranslator = false;
		foreach ($registered as $extension) {
			$extensions[] = $extension;
			$hasUi = $hasUi || $extension instanceof UIExtension;
			$hasTranslator = $hasTranslator || $extension instanceof TranslatorExtension;
		}

		$application = NetteInstalledVersions::get()->getVersion('nette/application');
		if (!$hasUi && ($application === null || version_compare($application, '3.3.0', '<'))) {
			$extensions[] = new UIExtension(null);
		}

		if (!$hasTranslator) {
			$extensions[] = new TranslatorExtension(null);
		}

		return $extensions;
	}

	/**
	 * @param list<Extension> $extensions
	 * @return array<string, class-string> tag name => extension class, as TemplateParser::addTags() registers them: a
	 *     later registration overwrites, an n:-prefixed name is an attribute only, a generator also becomes the n:,
	 *     n:inner- and n:tag- attribute
	 */
	private static function tagClassesByName(array $extensions): array
	{
		$classesByName = [];
		foreach ($extensions as $extension) {
			$class = get_class($extension);
			foreach ($extension->getTags() as $name => $parser) {
				$classesByName[$name] = $class;
				if (strpos($name, 'n:') === 0 || !self::isGenerator($parser)) {
					continue;
				}

				foreach (['n:', 'n:inner-', 'n:tag-'] as $prefix) {
					$classesByName[$prefix . $name] = $class;
				}
			}
		}

		return $classesByName;
	}

	/**
	 * @param mixed $parser
	 */
	private static function isGenerator($parser): bool
	{
		$subject = $parser instanceof stdClass ? $parser->subject : $parser;

		return is_callable($subject) && (new ReflectionFunction(Closure::fromCallable($subject)))->isGenerator();
	}

	/**
	 * @return array<string, bool>
	 */
	private static function features(Engine $engine): array
	{
		/** @var array<string, bool> $features */
		$features = self::privateValue(Engine::class, 'features', $engine);

		return $features;
	}

	/**
	 * @param array<string, mixed> $callables
	 * @return array<string, string>
	 */
	private static function origToLower(array $callables): array
	{
		$map = [];
		foreach (array_keys($callables) as $name) {
			$map[$name] = strtolower($name);
		}

		return $map;
	}

}
