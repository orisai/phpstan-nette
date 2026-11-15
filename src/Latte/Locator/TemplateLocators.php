<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Locator;

use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use function explode;
use function get_class;
use function ksort;
use function ltrim;
use function strtolower;
use const SORT_STRING;

// The registered template locators, by the methods they locate.
final class TemplateLocators
{

	/** @var array<string, list<array{string, TemplateLocator}>> lower-cased method name => [class, locator] */
	private array $byMethod = [];

	/** @var array<string, string> locator class => its file */
	private array $files = [];

	/**
	 * @param list<TemplateLocator> $locators
	 */
	public function __construct(array $locators)
	{
		foreach ($locators as $locator) {
			$file = (new ReflectionClass($locator))->getFileName();
			$this->files[get_class($locator)] = $file === false ? '' : $file;
			foreach ($locator->getCalls() as $call) {
				[$class, $method] = explode('::', $call, 2) + [1 => ''];
				$this->byMethod[strtolower($method)][] = [$class, $locator];
			}
		}

		ksort($this->files, SORT_STRING);
	}

	public function locates(string $methodName): bool
	{
		return isset($this->byMethod[strtolower($methodName)]);
	}

	/**
	 * @return array{TemplateLocator, string}|null the locator and the call it lists
	 */
	public function forMethod(ReflectionMethod $method): ?array
	{
		$declaring = $method->getDeclaringClass();
		foreach ($this->byMethod[strtolower($method->getName())] ?? [] as [$class, $locator]) {
			if (
				strtolower($declaring->getName()) === strtolower(ltrim($class, '\\'))
				|| self::extends($declaring, $class)
			) {
				return [$locator, $class . '::' . $method->getName()];
			}
		}

		return null;
	}

	/**
	 * @param ReflectionClass<object> $class
	 */
	private static function extends(ReflectionClass $class, string $ancestor): bool
	{
		try {
			return $class->isSubclassOf($ancestor);
		} catch (ReflectionException $e) {
			return false;
		}
	}

	/**
	 * @return array<string, string> locator class => its file
	 */
	public function getFiles(): array
	{
		return $this->files;
	}

}
