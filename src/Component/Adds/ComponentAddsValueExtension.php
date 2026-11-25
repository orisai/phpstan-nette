<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use OriPhpstan\Nette\Support\ComponentModelPackages;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;

// What the facts a worker resolves depend on beside the files: which installed packages relate to the component model.
final class ComponentAddsValueExtension implements ResultCacheValueExtension
{

	public const PACKAGES = 'packages';

	private ComponentModelPackages $packages;

	public function __construct(ComponentModelPackages $packages)
	{
		$this->packages = $packages;
	}

	public function getValue(string $key): string
	{
		return $this->packages->digest();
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
