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
 * Which code is first-party is the core's to say (ProjectPaths, VendorBoundary): the package compares a path with a
 * directory only where it asks another question.
 */
final class FirstPartyDefinitionTest extends BaseTestCase
{

	private const COMPARISON = '~\bstrncmp\(\s*\$\w+,\s*\$\w+\s*\.\s*(?:DIRECTORY_SEPARATOR|\'/\'),~';

	private const OTHER_QUESTIONS = [
		'Component/Adds/MethodImplementations.php' => 1,
		'Latte/Customs/ExtensionSourceSalt.php' => 1,
		'Support/ComponentModelPackages.php' => 1,
	];

	public function testNoOwnDefinition(): void
	{
		$source = dirname(__DIR__, 3) . '/src';
		$found = [];
		foreach (Finder::findFiles('*.php')->from($source) as $file) {
			$path = (string) $file;
			$count = preg_match_all(self::COMPARISON, FileSystem::read($path));
			if ($count !== 0 && $count !== false) {
				$found[substr($path, strlen($source) + 1)] = $count;
			}
		}

		ksort($found);
		self::assertSame(self::OTHER_QUESTIONS, $found);
	}

}
