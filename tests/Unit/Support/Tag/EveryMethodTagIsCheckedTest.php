<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support\Tag;

use OriPhpstan\Nette\Support\Tag\MethodTags;
use PHPStan\Testing\PHPStanTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_keys;
use function array_merge;
use function array_unique;
use function assert;
use function dirname;
use function file_get_contents;
use function is_array;
use function preg_match_all;
use function sort;
use function token_get_all;
use const T_CONSTANT_ENCAPSED_STRING;

/**
 * Every tag the library reads is a method tag an override inherits and keeps compatible, or is listed here with the
 * reason it is none.
 */
final class EveryMethodTagIsCheckedTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/** Tags that are no method tag an override inherits, and why. */
	private const NOT_METHOD_TAGS = [
		'@orisai-nette-form' => 'the prefix of every forms tag',
		'@orisai-nette-latte-generic-render' => 'not inherited yet',
		'@orisai-nette-form-read-type' => 'a class tag, and a catalog method tag the catalogs keep flat',
		'@orisai-nette-form-write-type' => 'a class tag',
		'@orisai-nette-form-write-spec' => 'a tag of the built-in catalog only',
		'@orisai-nette-form-choice' => 'a class tag',
		'@orisai-nette-form-choice-open' => 'a class tag',
		'@orisai-nette-form-wizard' => 'a class tag',
		'@orisai-nette-form-rule-cast' => 'a catalog method tag, the catalogs kept flat',
	];

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 2) . '/Forms/Inference/phpstan-test.neon'];
	}

	public function testEveryTagReadInSourcesIsAMethodTagOrListed(): void
	{
		$checked = [];
		foreach (self::getContainer()->getServicesByTag('orisai.nette.methodTags') as $area) {
			assert($area instanceof MethodTags);
			foreach ($area->getMethodTags() as $tag) {
				$checked[] = $tag->getName();
			}
		}

		$read = self::tagsReadInSources();
		$expected = array_unique(array_merge($checked, array_keys(self::NOT_METHOD_TAGS)));
		sort($checked);
		sort($expected);

		self::assertSame($expected, $read);
		foreach ($checked as $name) {
			self::assertArrayNotHasKey($name, self::NOT_METHOD_TAGS);
		}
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
