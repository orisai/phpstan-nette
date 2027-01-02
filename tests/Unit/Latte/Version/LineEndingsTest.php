<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Version;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\FactsFixtures;
use Tests\OriPhpstan\Nette\Toolkit\FactsJson;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use function str_replace;

/**
 * A template saved with CRLF line endings is the template saved with LF ones.
 */
final class LineEndingsTest extends BaseTestCase
{

	/**
	 * @dataProvider provideTemplates
	 */
	public function testATemplateWithCrlfLineEndings(string $source, string $relativePath): void
	{
		$withLf = str_replace("\r\n", "\n", $source);
		$withCrlf = str_replace("\n", "\r\n", $withLf);

		$lf = TestAdapter::create()->compile($withLf, 'LatteTpl_lines', $relativePath);
		$crlf = TestAdapter::create()->compile($withCrlf, 'LatteTpl_lines', $relativePath);

		self::assertEquals($lf->getResult(), $crlf->getResult());
		self::assertSame(FactsJson::encode($lf->getFacts()), FactsJson::encode($crlf->getFacts()));
		self::assertSame(
			FactsJson::encode($lf->getFacts()),
			FactsJson::encode(TestAdapter::create()->extractFacts($withCrlf, $relativePath)),
		);
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function provideTemplates(): iterable
	{
		foreach (FactsFixtures::all() as $name => [$path, $relativePath]) {
			yield $name => [FileSystem::read($path), $relativePath];
		}
	}

}
