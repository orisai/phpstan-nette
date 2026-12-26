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
use function explode;
use function realpath;
use function serialize;
use function unserialize;

/**
 * The types of a body are kept per body and configuration while the files the scope pass depended on declare the
 * same.
 */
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

		$declarations = 0;
		self::assertSame(1, $this->editEntries(static function (array $entry): array {
			foreach ($entry['types'] as $key => $type) {
				if ($type === "'hello'") {
					$entry['types'][$key] = "'kept'";
				}
			}

			return $entry;
		}));
		self::assertSame("'kept'", $this->typeOfStr());

		$this->editEntries(static function (array $entry) use (&$declarations): array {
			foreach ($entry['files'] as $dependency => $record) {
				[, $digest] = explode(' ', $record, 2) + [1 => null];
				if ($digest !== null) {
					$entry['files'][$dependency] = "of-another-body $digest";
					$declarations++;
				}
			}

			return $entry;
		});
		self::assertGreaterThan(0, $declarations);
		self::assertSame("'kept'", $this->typeOfStr(), 'a file declaring the same');

		$this->editEntries(static function (array $entry): array {
			foreach ($entry['files'] as $dependency => $_) {
				$entry['files'][$dependency] = 'stale';
			}

			return $entry;
		});
		self::assertSame("'hello'", $this->typeOfStr());
	}

	/**
	 * @param callable(array{types: array<string, string>, files: array<string, string>}): array<mixed> $edit
	 * @return int the number of the entries
	 */
	private function editEntries(callable $edit): int
	{
		$entries = 0;
		foreach (Finder::findFiles('*.ser')->from($this->cacheDirectory) as $file) {
			/** @var array{types: array<string, string>, files: array<string, string>} $entry */
			$entry = unserialize(FileSystem::read((string) $file));
			FileSystem::write((string) $file, serialize($edit($entry)));
			$entries++;
		}

		return $entries;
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
