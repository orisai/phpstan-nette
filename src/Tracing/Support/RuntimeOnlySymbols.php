<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Support;

use PHPStan\Reflection\BetterReflection\SourceStubber\ExtensionVersionProvider;
use ReflectionClass;
use ReflectionExtension;
use Throwable;
use function array_change_key_case;
use function array_keys;
use function class_exists;
use function constant;
use function file_get_contents;
use function get_loaded_extensions;
use function is_array;
use function is_string;
use function ksort;
use function preg_match;
use function strtolower;
use const SORT_STRING;

// The internal functions, classes and constants PHPStan reflects from the running PHP because its stubs lack them
// (spx_profiler_stop() is unknown without the spx extension and mixed with it); every other internal symbol is
// reflected from the stubs, whichever extensions are loaded. Lowercased: a mention is matched case-insensitively.
/**
 * @internal
 */
final class RuntimeOnlySymbols
{

	/** @var list<string>|null */
	private ?array $names;

	/**
	 * @param list<string>|null $names null for those of the running PHP
	 */
	public function __construct(?array $names = null)
	{
		$this->names = $names;
	}

	/**
	 * @return list<string>
	 */
	public function names(): array
	{
		return $this->names ??= self::ofRunningPhp();
	}

	/**
	 * @return list<string>
	 */
	private static function ofRunningPhp(): array
	{
		$stubbed = self::stubbed();
		$names = [];
		foreach (get_loaded_extensions() as $extensionName) {
			$extension = new ReflectionExtension($extensionName);
			$symbols = array_keys($extension->getFunctions());
			foreach ($extension->getClassNames() as $className) {
				$symbols[] = $className;
			}

			foreach (array_keys($extension->getConstants()) as $constantName) {
				$symbols[] = $constantName;
			}

			foreach ($symbols as $symbol) {
				$symbol = strtolower($symbol);
				if ($stubbed === null || !isset($stubbed[$symbol])) {
					$names[$symbol] = true;
				}
			}
		}

		ksort($names, SORT_STRING);

		return array_keys($names);
	}

	// Every name the stubs declare, in any extension version. Null where the map cannot be found: then every internal
	// symbol counts.

	/**
	 * @return array<string, true>|null
	 */
	private static function stubbed(): ?array
	{
		try {
			// @phpstan-ignore phpstanApi.classConstant (its file names the scoped stubs map)
			$providerFile = (new ReflectionClass(ExtensionVersionProvider::class))->getFileName();
			$source = $providerFile === false ? false : file_get_contents($providerFile);
			if (
				!is_string($source)
				|| preg_match(
					'~^use ([\w\\\\]+\\\\JetBrains\\\\PHPStormStub\\\\PhpStormStubsMap);~m',
					$source,
					$match,
				) !== 1
				|| !class_exists($match[1])
			) {
				return null;
			}

			$stubsMap = $match[1];
			$maps = [
				constant($stubsMap . '::CLASSES'),
				constant($stubsMap . '::FUNCTIONS'),
				constant($stubsMap . '::CONSTANTS'),
			];
			foreach (constant($stubsMap . '::EXTENSION_VERSIONS') as $versions) {
				foreach ($versions as $map) {
					$maps[] = $map['classes'];
					$maps[] = $map['functions'];
					$maps[] = $map['constants'];
				}
			}
		} catch (Throwable $e) {
			return null;
		}

		$stubbed = [];
		foreach ($maps as $map) {
			if (!is_array($map)) {
				return null;
			}

			foreach (array_change_key_case($map) as $name => $_) {
				$stubbed[(string) $name] = true;
			}
		}

		return $stubbed;
	}

}
