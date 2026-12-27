<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Cache;

use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class DependencyRecorderTest extends BaseTestCase
{

	public function testFilesAreToldFromEveryOtherDependency(): void
	{
		$absent = DependencyRecorder::absentClassDependencyKey('Missing');
		$fingerprint = "\0fingerprint\x1fform";
		$value = "\0value\x1fExtension\x1fclass\0consumer";

		self::assertSame(
			[['/a.php', '/b.php'], [$absent => '', $fingerprint => 'f', $value => 'v']],
			DependencyRecorder::split([
				'/a.php' => 'a',
				$absent => '',
				$fingerprint => 'f',
				'/b.php' => 'b',
				$value => 'v',
			]),
		);
	}

}
