<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use Nette\Utils\Finder;
use OriPhpstan\Nette\Component\ComponentTracingCodeVersion;
use OriPhpstan\Nette\Forms\Cache\FormsCodeVersion;
use OriPhpstan\Nette\Latte\Cache\LatteCodeVersion;
use OriPhpstan\Nette\LatteForms\LatteFormsCodeVersion;
use OriPhpstan\Trace\Support\SourceTreeDigest;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\SourceReach;
use function array_flip;
use function array_keys;
use function array_map;
use function dirname;
use function explode;
use function implode;
use function sha1_file;
use function sort;
use function str_replace;
use function strlen;
use function strncmp;
use function substr;
use const DIRECTORY_SEPARATOR;

final class CodeVersionSaltReachTest extends BaseTestCase
{

	private static ?SourceReach $reach = null;

	/**
	 * @return array<string, array{string, callable(): string}>
	 */
	public static function provideSalts(): array
	{
		return [
			LatteCodeVersion::class => ['Latte', static fn (): string => LatteCodeVersion::filesDigest()],
			FormsCodeVersion::class => ['Forms', static fn (): string => FormsCodeVersion::filesDigest()],
			LatteFormsCodeVersion::class => ['LatteForms', static fn (): string => LatteFormsCodeVersion::filesDigest()],
			ComponentTracingCodeVersion::class => [
				'Component/Tracing',
				static fn (): string => ComponentTracingCodeVersion::filesDigest(),
			],
		];
	}

	/**
	 * @param callable(): string $digest
	 *
	 * @dataProvider provideSalts
	 */
	public function testTheSaltCoversEveryFileItsOwnerCanReach(string $owner, callable $digest): void
	{
		$src = self::src();
		$salted = array_flip(explode('|', $digest()));

		$missing = [];
		foreach (self::reach()->from($owner) as $file) {
			if (!isset($salted[$file . ':' . sha1_file(self::path($src, $file))])) {
				$missing[self::area($file)][] = $file;
			}
		}

		self::assertSame(
			[],
			array_keys($missing),
			'src/' . $owner . ' reaches sources its salt does not cover, e.g. ' . implode(', ', array_map(
				static fn (array $files): string => $files[0],
				$missing,
			)),
		);
	}

	public function testEveryCodeVersionClassIsChecked(): void
	{
		$src = self::src();
		$found = [];
		foreach (Finder::findFiles('*CodeVersion.php')->from($src) as $file) {
			$relative = str_replace(DIRECTORY_SEPARATOR, '/', substr((string) $file, strlen($src) + 1, -4));
			$found[] = 'OriPhpstan\\Nette\\' . str_replace('/', '\\', $relative);
		}

		sort($found);
		$checked = array_keys(self::provideSalts());
		sort($checked);

		self::assertSame($checked, $found);
	}

	private static function reach(): SourceReach
	{
		return self::$reach ??= SourceReach::of(['' => self::src(), 'Tracing' => SourceTreeDigest::traceSources()]);
	}

	private static function src(): string
	{
		return dirname(__DIR__, 3) . '/src';
	}

	private static function path(string $src, string $file): string
	{
		return strncmp($file, 'Tracing/', 8) === 0
			? SourceTreeDigest::traceSources() . substr($file, 7)
			: $src . '/' . $file;
	}

	private static function area(string $file): string
	{
		$parts = explode('/', $file);

		return $parts[0] === 'Component' && isset($parts[2]) ? $parts[0] . '/' . $parts[1] : $parts[0];
	}

}
