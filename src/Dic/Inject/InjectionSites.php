<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use function explode;
use function ltrim;
use function preg_match;
use function strncmp;
use function strtolower;

/**
 * @phpstan-type Site array{0: string, 1: string|null, 2: array<string, true>}
 */
// Where a compiled container creates an object and which members it sets on it, read from the generated code alone:
// a service's createService<Name>() and a generated factory's create(), the class its `new` creates (or the declared
// return type), the methods it calls and the properties it assigns on `$service` (InjectExtension compiles inject
// methods and properties as such setups, nette/di 3.1 and 3.2, the lazy ghost's initializer included). An object
// another service's method makes (`$service = $this->getService('maker')->make()`) is the service's declared type and
// gets the setups the container compiles for it, as any other (ruling of 2026-11-26). `*` is a callInjects() on the
// object.
final class InjectionSites
{

	public const ALL = '*';

	// A method of the container class; its parameters and return type may wrap onto the next lines.
	private const METHOD = '~^\t(?:(?:public|protected|private|static|final) )*function (\w+)\((?:\)(?:: \??\\\\?([\w\\\\]+))?)?~';

	// The end of a wrapped signature, with the return type.
	private const SIGNATURE_END = '~^\t+\)(?:: \??\\\\?([\w\\\\]+))?(?: \{)?\s*$~';

	// A value the definition creates otherwise; not an accessor's or an alias's getService(), nor the container itself.
	private const OTHER_CREATION = '~^\s+(?:\$service = |return (?!\$service;|\$this;|\$this->(?:container->)?getService\([^()]*\);))~';

	private const PRODUCT = '~^\t\t\t(?:(?:public|protected|private|static|final) )*function (\w+)\((?:[^)]*\)(?:: \??\\\\?([\w\\\\]+))?)?~';

	/**
	 * @return array{array<string, Site>, list<Site>}
	 */
	public static function extract(string $code): array
	{
		$services = [];
		$products = [];
		$service = null;
		$product = null;
		$site = null;
		foreach (explode("\n", $code) as $line) {
			if (preg_match(self::METHOD, $line, $m) === 1) {
				self::close($site, $service, $product, $services, $products);
				$service = strncmp($m[1], 'createService', 13) === 0 ? $m[1] : null;
				$product = null;
				$site = $service === null ? null : [$m[1], ($m[2] ?? '') === '' ? null : $m[2], [], false];

				continue;
			}

			if ($service !== null && preg_match(self::PRODUCT, $line, $m) === 1) {
				self::close($site, $service, $product, $services, $products);
				$product = $m[1];
				$site = $m[1] === '__construct' ? null : [$service . '::' . $m[1] . '()', ($m[2] ?? '') === '' ? null : $m[2], [], false];

				continue;
			}

			if ($site === null) {
				continue;
			}

			if (!$site[3] && $site[1] === null && preg_match(self::SIGNATURE_END, $line, $m) === 1) {
				$site[1] = ($m[1] ?? '') === '' ? null : $m[1];

				continue;
			}

			if (preg_match(
				'~^\s+(?:\$service = |return )new (?:\\\\?ReflectionClass\(\\\\?([\w\\\\]+)::class\)->newLazy\w+|\\\\?([\w\\\\]+))~',
				$line,
				$m,
			) === 1) {
				if ($m[1] !== '' || strtolower($m[2]) !== 'class') {
					$site[1] = $m[1] !== '' ? $m[1] : $m[2];
				}

				$site[3] = true;
			} elseif (preg_match(self::OTHER_CREATION, $line) === 1) {
				$site[3] = true;
			}

			if (preg_match('~\$service->(\w+)(\(| = )~', $line, $m) === 1) {
				$site[2][$m[2] === '(' ? strtolower($m[1]) : '$' . $m[1]] = true;
			}

			if (preg_match('~callInjects\((?:\$this(?:->container)?, )?\$service\)~', $line) === 1) {
				$site[2][self::ALL] = true;
			}
		}

		self::close($site, $service, $product, $services, $products);

		return [$services, $products];
	}

	/**
	 * @param array{0: string, 1: string|null, 2: array<string, true>, 3: bool}|null $site
	 * @param array<string, Site> $services
	 * @param list<Site> $products
	 */
	private static function close(
		?array $site,
		?string $service,
		?string $product,
		array &$services,
		array &$products
	): void
	{
		if ($site === null || !$site[3]) {
			return;
		}

		$value = [$site[0], $site[1] === null ? null : ltrim($site[1], '\\'), $site[2]];
		if ($product === null) {
			if ($service !== null) {
				$services[strtolower($service)] = $value;
			}
		} elseif ($site[1] !== null || $site[2] !== []) {
			$products[] = $value;
		}
	}

}
