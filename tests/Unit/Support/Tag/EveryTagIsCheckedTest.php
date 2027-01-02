<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support\Tag;

use OriPhpstan\Nette\Support\Tag\ClassTags;
use OriPhpstan\Nette\Support\Tag\MethodTags;
use OriPhpstan\Nette\Support\Tag\TagChecks;
use OriPhpstan\Trace\Support\PackageTag;
use PHPStan\Testing\PHPStanTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_keys;
use function array_unique;
use function array_values;
use function assert;
use function dirname;
use function file_get_contents;
use function is_array;
use function preg_match_all;
use function sort;
use function token_get_all;
use const T_CONSTANT_ENCAPSED_STRING;

/**
 * Every tag the library reads is defined, and one an override or a subclass inherits is a method or class tag it keeps
 * compatible.
 */
final class EveryTagIsCheckedTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 2) . '/Forms/Inference/phpstan-test.neon'];
	}

	public function testEveryInheritedTagIsAMethodOrClassTag(): void
	{
		$checked = [];
		foreach (self::getContainer()->getServicesByTag('orisai.nette.methodTags') as $area) {
			assert($area instanceof MethodTags);
			foreach ($area->getMethodTags() as $tag) {
				$checked[] = $tag->getName();
			}
		}

		foreach (self::getContainer()->getServicesByTag('orisai.nette.classTags') as $area) {
			assert($area instanceof ClassTags);
			foreach ($area->getClassTags() as $tag) {
				$checked[] = $tag->getName();
			}
		}

		$checked = array_values(array_unique($checked));

		sort($checked);
		$inherited = [];
		foreach (self::definitions() as $tag) {
			if ($tag->getInheritance() === PackageTag::Inherited) {
				$inherited[] = $tag->getName();
			}
		}

		sort($inherited);

		self::assertSame($inherited, $checked);
	}

	public function testEveryTagReadInSourcesIsDefined(): void
	{
		$defined = ['@orisai-nette-form'];
		foreach (self::definitions() as $tag) {
			$defined[] = $tag->getName();
		}

		sort($defined);

		self::assertSame(self::tagsReadInSources(), $defined);
	}

	/**
	 * @return list<PackageTag>
	 */
	private static function definitions(): array
	{
		$tags = [];
		foreach (self::getContainer()->getServicesByTag('orisai.nette.tagChecks') as $area) {
			assert($area instanceof TagChecks);
			$tags = [...$tags, ...$area->getTags()];
		}

		return $tags;
	}

	/**
	 * @return list<string> the tags string literals of the sources spell, sorted
	 */
	private static function tagsReadInSources(): array
	{
		$tags = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 4) . '/src'));
		foreach ($files as $file) {
			assert($file instanceof SplFileInfo);
			if ($file->getExtension() !== 'php') {
				continue;
			}

			foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
				if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
					continue;
				}

				preg_match_all('~@orisai-nette-[a-z]+(?:-[a-z]+)*~', $token[1], $matches);
				foreach ($matches[0] as $tag) {
					$tags[$tag] = true;
				}
			}
		}

		$tags = array_keys($tags);
		sort($tags);

		return $tags;
	}

}
