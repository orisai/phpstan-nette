<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use OriPhpstan\Nette\Support\PackageType;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use function sha1;
use function strrpos;
use function substr;

// Keyed by a class and a child name, valued by everything that may add the child to an object of the class after its
// constructor (ComponentAdds) and by the package type, which decides whether a subclass outside first-party code may
// declare its factory: a read judged certain depends on adds anywhere, not only in the files it read.
final class ComponentAddValues implements ResultCacheValueExtension
{

	private ComponentAdds $adds;

	private string $packageType;

	public function __construct(ComponentAdds $adds, PackageType $packageType)
	{
		$this->adds = $adds;
		$this->packageType = $packageType->get();
	}

	public function getValue(string $key): string
	{
		$separator = strrpos($key, '::');
		if ($separator === false) {
			return '';
		}

		return sha1(
			$this->packageType . "\0" . $this->adds->value(substr($key, 0, $separator), substr($key, $separator + 2)),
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
