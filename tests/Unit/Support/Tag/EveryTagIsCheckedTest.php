<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support\Tag;

use OriPhpstan\Nette\Support\Tag\ClassTags;
use OriPhpstan\Nette\Support\Tag\MethodTags;
use OriPhpstan\Nette\Support\Tag\TagChecks;
use PHPStan\Testing\PHPStanTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_keys;
use function array_merge;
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
 * Every tag the library reads is a method or class tag an override or a subclass inherits and keeps compatible, or is
 * listed here with the reason it is none.
 */
final class EveryTagIsCheckedTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/** Tags that are no tag an override or a subclass inherits, and why. */
	private const NOT_CHECKED_TAGS = [
		'@orisai-nette-component-generic' => 'says how the class itself is used, a subclass repeats it',
		'@orisai-nette-component-scope' => 'the lines of a class and its ancestors add up, none contradicts another',
		'@orisai-nette-form' => 'the prefix of every forms tag',
		'@orisai-nette-form-write-spec' => 'a tag of the built-in catalog only',
		'@orisai-nette-form-rule-cast' => 'a catalog method tag, the catalogs kept flat',
	];

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 2) . '/Forms/Inference/phpstan-test.neon'];
	}

	public function testEveryTagReadInSourcesIsCheckedOrListed(): void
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

		$read = self::tagsReadInSources();
		$expected = array_unique(array_merge($checked, array_keys(self::NOT_CHECKED_TAGS)));
		sort($checked);
		sort($expected);

		self::assertSame($expected, $read);
		foreach ($checked as $name) {
			self::assertArrayNotHasKey($name, self::NOT_CHECKED_TAGS);
		}
	}

	public function testEveryTagReadInSourcesHasAPlaceItIsCheckedIn(): void
	{
		$placed = ['@orisai-nette-form'];
		foreach (self::getContainer()->getServicesByTag('orisai.nette.tagChecks') as $area) {
			assert($area instanceof TagChecks);
			foreach ($area->getPlaces() as $place) {
				$placed[] = $place->getTag();
			}
		}

		sort($placed);

		self::assertSame(self::tagsReadInSources(), $placed);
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
