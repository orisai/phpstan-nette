<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use OriPhpstan\Nette\Support\PackageType;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use function sha1;
use function strlen;
use function strncmp;
use function strrpos;
use function substr;

// Keyed by a class and a child name, valued by everything that may add the child to an object of the class after its
// constructor (ComponentAdds) and by the package type, which decides whether a subclass outside first-party code may
// declare its factory: a read judged certain depends on adds anywhere, not only in the files it read.
final class ComponentAddValues implements ResultCacheValueExtension
{

	private const ALL = '*';

	private ComponentAdds $adds;

	private string $packageType;

	public function __construct(ComponentAdds $adds, PackageType $packageType)
	{
		$this->adds = $adds;
		$this->packageType = $packageType->get();
	}

	public static function allKey(string $className, string $name): string
	{
		return self::ALL . ComponentAdds::key($className, $name);
	}

	public function getValue(string $key): string
	{
		$all = strncmp($key, self::ALL, strlen(self::ALL)) === 0;
		if ($all) {
			$key = substr($key, strlen(self::ALL));
		}

		$separator = strrpos($key, '::');
		if ($separator === false) {
			return '';
		}

		$className = substr($key, 0, $separator);
		$name = substr($key, $separator + 2);

		return sha1(
			$this->packageType . "\0" . ($all
				? $this->adds->allReasonsValue($className, $name)
				: $this->adds->value($className, $name)),
		);
	}

	public function keyToResultCache(string $key): string
	{
		return $key;
	}

	public function keyFromResultCache(string $storedKey): string
	{
		return $storedKey;
	}

}
