<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use OriPhpstan\Nette\Latte\Bridge\ValueDependencyLog;
use PHPStan\Analyser\ValueDependencyCollector;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\FixtureFailingValueExtension;

final class ValueDependencyLogTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testRecordedValuesMalformedOrOfAFailingExtensionAreNotCurrent(): void
	{
		$log = new ValueDependencyLog(self::getContainer()->getByType(ValueDependencyCollector::class));

		self::assertFalse($log->isCurrent('values'));
		self::assertFalse($log->isCurrent([[FixtureFailingValueExtension::class, 'key']]));
		self::assertFalse($log->isCurrent([[FixtureFailingValueExtension::class, 'key', 'value']]));
		self::assertTrue($log->isCurrent([]));

		$log->begin();
		$log->recordCurrent([[FixtureFailingValueExtension::class, 'key']]);
		self::assertSame([[FixtureFailingValueExtension::class, 'key', '']], $log->end());
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/valueDependencyLog.neon'];
	}

}
