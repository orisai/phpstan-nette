<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LiteralAssignmentPresenter;
use function dirname;
use function is_array;
use function realpath;
use function serialize;
use function unserialize;

// The types of a body are kept per body and configuration: a later trace reads them without a scope pass while the
// files the pass depended on keep their content, and a pass computes them again once one does not.
final class ScopeValueTyperCacheTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private string $cacheDirectory;

	protected function setUp(): void
	{
		parent::setUp();
		$this->cacheDirectory = TempDirectory::inProject('scope-value-cache');
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->cacheDirectory);
		parent::tearDown();
	}

	public function testAKeptEntryAnswersWithoutAPassWhileItsDependenciesStayTheSame(): void
	{
		self::assertSame("'hello'", $this->typeOfStr());

		$entries = 0;
		foreach (Finder::findFiles('*.ser')->from($this->cacheDirectory) as $file) {
			$entry = unserialize(FileSystem::read((string) $file));
			self::assertIsArray($entry);
			$types = $entry['types'];
			self::assertIsArray($types);
			foreach ($types as $key => $type) {
				if ($type === "'hello'") {
					$types[$key] = "'kept'";
				}
			}

			$entry['types'] = $types;
			FileSystem::write((string) $file, serialize($entry));
			$entries++;
		}

		self::assertSame(1, $entries);
		self::assertSame("'kept'", $this->typeOfStr());

		foreach (Finder::findFiles('*.ser')->from($this->cacheDirectory) as $file) {
			$entry = unserialize(FileSystem::read((string) $file));
			self::assertTrue(is_array($entry) && is_array($entry['files']));
			$files = $entry['files'];
			foreach ($files as $dependency => $hash) {
				$files[$dependency] = 'stale';
			}

			$entry['files'] = $files;
			FileSystem::write((string) $file, serialize($entry));
		}

		self::assertSame("'hello'", $this->typeOfStr());
	}

	private function typeOfStr(): string
	{
		$appRoot = realpath(__DIR__ . '/../Fixtures/App');
		self::assertNotFalse($appRoot);
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		self::assertInstanceOf(Parser::class, $parser);
		$walk = new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries($parser),
			[$appRoot],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($appRoot)),
			ScopeValueTypers::create(
				self::getContainer(),
				new LatteAnalysisCache($this->cacheDirectory, 'test'),
			),
		);

		return $walk->factsFor(LiteralAssignmentPresenter::class)->getAssignments()['str']->getTypeString();
	}

}
