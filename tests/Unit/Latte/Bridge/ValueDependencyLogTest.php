<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use OriPhpstan\Nette\Latte\Bridge\ValueDependencyLog;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use PHPStan\Analyser\ValueDependencyCollector;
use PHPStan\DependencyInjection\ExtensionsCollection;
use PHPStan\File\FileHelper;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use function get_class;
use function getcwd;

final class ValueDependencyLogTest extends TestCase
{

	public function testRecordedValuesMalformedOrOfAFailingExtensionAreNotCurrent(): void
	{
		$failing = new class implements ResultCacheValueExtension {

			public function getValue(string $key): string
			{
				throw new RuntimeException('The value cannot be read.');
			}

			public function keyToResultCache(string $key): string
			{
				return $key;
			}

			public function keyFromResultCache(string $storedKey): string
			{
				return $storedKey;
			}

		};

		$log = new ValueDependencyLog(new ValueDependencyCollector(
			new class ($failing) implements ExtensionsCollection {

				private ResultCacheValueExtension $extension;

				public function __construct(ResultCacheValueExtension $extension)
				{
					$this->extension = $extension;
				}

				public function getAll(): array
				{
					return [$this->extension];
				}

			},
			new FileHelper((string) getcwd()),
		));

		self::assertFalse($log->isCurrent('values'));
		self::assertFalse($log->isCurrent([[get_class($failing), 'key']]));
		self::assertFalse($log->isCurrent([[get_class($failing), 'key', 'value']]));
		self::assertTrue($log->isCurrent([]));

		$log->begin();
		$log->recordCurrent([[get_class($failing), 'key']]);
		self::assertSame([[get_class($failing), 'key', '']], $log->end());
	}

}
