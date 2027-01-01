<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Architecture;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function dirname;
use function ksort;
use function preg_match_all;
use function strlen;
use function substr;

/**
 * A class name of the analysed code is asked of PHPStan's reflection: PHP would load the file, whose warning is then a
 * finding of the first run only and whose compile error ends the process.
 */
final class LoadedClassesTest extends BaseTestCase
{

	private const BY_NAME = '~\bis_subclass_of\(|\bis_a\((?:[^()]|(\((?:[^()]|(?1))*\)))*,\s*true,?\s*\)~';

	private const LOADED_ON_PURPOSE = [
		'Dic/Metadata/ContainerMetadataFactory.php' => 1,
		'Latte/Declarations/CommonClassAncestor.php' => 1,
		'Latte/Includes/FactoryProvidedVars.php' => 2,
	];

	public function testNoOtherClassIsLoaded(): void
	{
		$source = dirname(__DIR__, 3) . '/src';
		$found = [];
		foreach (Finder::findFiles('*.php')->from($source) as $file) {
			$path = (string) $file;
			$count = preg_match_all(self::BY_NAME, FileSystem::read($path));
			if ($count !== 0 && $count !== false) {
				$found[substr($path, strlen($source) + 1)] = $count;
			}
		}

		ksort($found);
		self::assertSame(self::LOADED_ON_PURPOSE, $found);
	}

}
