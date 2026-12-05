<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

// shipmonk/dead-code-detector 1.5 reads every public property a typed template declares (its LatteUsageProvider), which
// hides what the detector and the library's TemplateUsageProvider report of them; a test pinning those runs without it.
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
