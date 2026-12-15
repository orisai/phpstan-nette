<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use OriPhpstan\Nette\Latte\Bridge\Callers\MethodCallsValueExtension;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class MethodCallsValueExtensionTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAStoredKeyIsValuedAsTheMethodNameItNames(): void
	{
		$extension = null;
		foreach (self::getContainer()->getServicesByTag(ResultCacheValueExtension::EXTENSION_TAG) as $service) {
			if ($service instanceof MethodCallsValueExtension) {
				$extension = $service;
			}
		}

		self::assertNotNull($extension);
		$key = $extension->keyFromResultCache($extension->keyToResultCache('render'));
		self::assertSame('render', $key);
		self::assertSame($extension->getValue('Render'), $extension->getValue($key));
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/renderFactsSnapshot.neon'];
	}

}
