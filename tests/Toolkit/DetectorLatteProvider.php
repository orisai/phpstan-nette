<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

/**
 * shipmonk/dead-code-detector's LatteUsageProvider, which reads every public property of a typed template; a test
 * pinning the library's own answer runs without it.
 */
final class DetectorLatteProvider
{

	public static function exists(): bool
	{
		return InstalledVersionsGuard::satisfies('shipmonk/dead-code-detector', '>=1.5');
	}

	/**
	 * @return array<string, array<string, array<string, array<string, bool>>>>
	 */
	public static function switched(bool $enabled): array
	{
		return self::exists() ? ['shipmonkDeadCode' => ['usageProviders' => ['latte' => ['enabled' => $enabled]]]] : [];
	}

}
