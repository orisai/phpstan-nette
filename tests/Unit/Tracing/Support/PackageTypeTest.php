<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Support;

use OriPhpstan\Nette\Tracing\Support\PackageType;
use OriPhpstan\Nette\Tracing\Support\ProjectInstalledVersions;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class PackageTypeTest extends BaseTestCase
{

	private const PACKAGE = 'orisai/phpstan-nette';

	/**
	 * @return iterable<string, array{array<string, mixed>, 'project'|'library'|null, string}>
	 */
	public static function provideTypes(): iterable
	{
		yield 'a project' => [['name' => 'app/app', 'type' => 'project'], null, PackageType::PROJECT];
		yield 'a library' => [['name' => 'lib/lib', 'type' => 'library'], null, PackageType::LIBRARY];
		yield 'any other type' => [['name' => 'lib/lib', 'type' => 'phpstan-extension'], null, PackageType::LIBRARY];
		yield 'no type' => [['name' => 'lib/lib'], null, PackageType::LIBRARY];
		yield 'a configured library' => [['type' => 'project'], PackageType::LIBRARY, PackageType::LIBRARY];
		yield 'a configured project' => [['type' => 'library'], PackageType::PROJECT, PackageType::PROJECT];
	}

	/**
	 * @param array<string, mixed> $root
	 * @param 'project'|'library'|null $configured
	 *
	 * @dataProvider provideTypes
	 */
	public function testTheRootComposerTypeUnlessConfigured(array $root, ?string $configured, string $expected): void
	{
		$installed = ProjectInstalledVersions::fromRawData([
			['root' => $root, 'versions' => [self::PACKAGE => ['version' => '1.0.0.0']]],
		], self::PACKAGE);

		self::assertSame($expected, (new PackageType($configured, $installed))->get());
	}

}
