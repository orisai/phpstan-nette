<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Trace\Unit\Support;

use Composer\InstalledVersions;
use OriPhpstan\Trace\Support\ProjectInstalledVersions;
use Tests\OriPhpstan\Trace\Toolkit\BaseTestCase;
use function strncmp;

final class ProjectInstalledVersionsTest extends BaseTestCase
{

	private const PACKAGE = 'acme/phpstan-extension';

	private const INSTALLED = 'phpunit/phpunit';

	private const PHAR_INSTALL = [
		'root' => ['name' => 'phpstan/phpstan-src'],
		'versions' => [
			'phpstan/phpstan-src' => ['version' => '2.2.16.0', 'install_path' => 'phar:///phpstan.phar'],
			'nette/di' => ['version' => '3.1.10.0', 'install_path' => 'phar:///phpstan.phar/vendor/nette/di'],
		],
	];

	private const PROJECT_INSTALL = [
		'root' => ['name' => 'acme/app'],
		'versions' => [
			'acme/app' => ['version' => 'dev-main', 'install_path' => '/app'],
			'acme/phpstan-extension' => ['version' => '1.0.0.0', 'install_path' => '/app/vendor/acme/phpstan-extension'],
			'phpstan/phpstan' => ['version' => '2.2.16.0', 'install_path' => '/app/vendor/phpstan/phpstan'],
			'nette/di' => ['version' => '3.2.7.0', 'pretty_version' => 'v3.2.7', 'install_path' => '/app/vendor/nette/di'],
		],
	];

	public function testSelectsTheInstallListingThisExtensionRegardlessOfOrder(): void
	{
		foreach ([[self::PHAR_INSTALL, self::PROJECT_INSTALL], [self::PROJECT_INSTALL, self::PHAR_INSTALL]] as $rawData) {
			$versions = ProjectInstalledVersions::fromRawData($rawData, self::PACKAGE);

			self::assertSame('3.2.7.0', $versions->getVersion('nette/di'));
			self::assertSame('v3.2.7', $versions->getPrettyVersion('nette/di'));
			self::assertNull($versions->getPrettyVersion('phpstan/phpstan'));
			self::assertSame('/app/vendor/nette/di', $versions->getInstallPath('nette/di'));
			self::assertSame('2.2.16.0', $versions->getVersion('phpstan/phpstan'));
			self::assertNull($versions->getVersion('phpstan/phpstan-src'));
			self::assertNull($versions->getVersion('nette/utils'));
		}
	}

	public function testNoInstallListingThisExtensionKnowsNothing(): void
	{
		$versions = ProjectInstalledVersions::fromRawData([self::PHAR_INSTALL], self::PACKAGE);

		self::assertNull($versions->getVersion('nette/di'));
		self::assertNull($versions->getPrettyVersion('nette/di'));
		self::assertNull($versions->getInstallPath('nette/di'));
	}

	public function testRealInstallAgreesWithComposerOnThisExtensionsOwnEntry(): void
	{
		self::assertSame(
			InstalledVersions::getInstallPath(self::root()),
			ProjectInstalledVersions::get(self::root())->getInstallPath(self::root()),
		);
	}

	// The install root of a package and everything below it belong to the package; the root
	// package's own files are first-party.
	public function testPackageContainingResolvesInstalledPackagesOnly(): void
	{
		$versions = ProjectInstalledVersions::get(self::root());
		$phpunitRoot = (string) $versions->getInstallPath(self::INSTALLED);

		self::assertSame(self::INSTALLED, $versions->packageContaining($phpunitRoot . '/composer.json'));
		self::assertSame(self::INSTALLED, $versions->packageContaining($phpunitRoot));
		self::assertNull($versions->packageContaining(__FILE__));
		self::assertNull($versions->packageContaining(__DIR__ . '/does-not-exist.php'));
	}

	// The root package of the project's own install: PHPStan's phar registers an install of its own first, which lists
	// phpunit/phpunit too.
	private static function root(): string
	{
		foreach (InstalledVersions::getAllRawData() as $install) {
			$phar = strncmp($install['root']['install_path'], 'phar://', 7) === 0;
			if (!$phar && isset($install['versions'][self::INSTALLED])) {
				return $install['root']['name'];
			}
		}

		self::fail('No install lists ' . self::INSTALLED);
	}

}
