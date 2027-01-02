<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use Composer\Autoload\ClassLoader;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Json;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Nette\Support\Presenter\PresenterNamesFactory;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LocatedMailerLocator;
use function array_keys;
use function array_merge;
use function array_unique;
use function dirname;
use function getenv;
use function is_array;
use function is_string;
use function ksort;
use function realpath;
use function strtr;
use const SORT_STRING;

/**
 * @group latte31
 * @group nette33
 * @group componentModel4
 */
final class RenderFactsSnapshotTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const Corpora = [
		'app' => [__DIR__ . '/Fixtures/App', __DIR__ . '/Fixtures/presenter-mapping-container-loader.php'],
		'fleet' => [__DIR__ . '/Fixtures/Fleet', __DIR__ . '/Fixtures/fleet-mapping-container-loader.php'],
		'latteForms' => [__DIR__ . '/../../LatteForms/Fixtures', null],
	];

	/**
	 * @param key-of<self::Corpora> $corpus
	 *
	 * @dataProvider provideCorpus
	 */
	public function testRenderFactsOfEveryClassOfTheCorpus(string $corpus): void
	{
		$roots = [];
		foreach (self::Corpora as [$directory]) {
			$roots[] = self::real($directory);
		}

		[$directory, $loader] = self::Corpora[$corpus];
		$root = self::real($directory);
		$walk = new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries($this->parser('currentPhpVersionRichParser'), $this->parser('php8Parser'), $roots),
			$roots,
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(
				$loader,
				[],
				dirname($root),
				null,
				null,
				null,
				new PresenterNamesFactory(self::createReflectionProvider()),
			),
			ScopeValueTypers::create(self::getContainer()),
			[],
			[new LocatedMailerLocator()],
		);

		$facts = [];
		foreach ($this->classNames($root) as $className) {
			$facts[$className] = $walk->factsFor($className)->toArray();
		}

		$library = self::real(__DIR__ . '/../../../..');
		$snapshot = __DIR__ . '/Snapshots/render-facts.' . $corpus . '.json';
		$vendor = self::real(dirname((string) (new ReflectionClass(ClassLoader::class))->getFileName(), 2));
		$actual = self::relativized($facts, [$vendor => '%root%/vendor', $library => '%root%']);
		if (getenv('UPDATE_SNAPSHOTS') === '1') {
			FileSystem::write($snapshot, Json::encode($actual, Json::PRETTY) . "\n");
		}

		self::assertFileExists(
			$snapshot,
			'Run with UPDATE_SNAPSHOTS=1 to generate the snapshot, then review its diff.',
		);
		$expected = Json::decode(FileSystem::read($snapshot), Json::FORCE_ARRAY);
		self::assertIsArray($expected);

		$differing = [];
		foreach (array_unique(array_merge(array_keys($expected), array_keys($actual))) as $className) {
			if (($expected[$className] ?? null) !== ($actual[$className] ?? null)) {
				$differing[] = $className;
			}
		}

		self::assertSame([], $differing, 'Render facts differ from the snapshot; UPDATE_SNAPSHOTS=1 rewrites it.');
		self::assertSame([], self::emptyReasons($actual, ''), 'A reason a tip names is never empty.');
	}

	/**
	 * @param array<mixed> $facts
	 * @return list<string>
	 */
	private static function emptyReasons(array $facts, string $path): array
	{
		$found = [];
		foreach ($facts as $key => $value) {
			if ($key === 'reason' && $value === '') {
				$found[] = $path;
			} elseif (is_array($value)) {
				$found = array_merge($found, self::emptyReasons($value, $path . '/' . $key));
			}
		}

		return $found;
	}

	/**
	 * @return iterable<string, array{key-of<self::Corpora>}>
	 */
	public static function provideCorpus(): iterable
	{
		foreach (array_keys(self::Corpora) as $corpus) {
			yield $corpus => [$corpus];
		}
	}

	/**
	 * @return list<string>
	 */
	private function classNames(string $root): array
	{
		$names = [];
		foreach (Finder::findFiles('*.php')->from($root) as $file) {
			// Loaded first: a file declaring two classes is otherwise found by its second class only once another test
			// has loaded it.
			require_once (string) $file;
			foreach ((new NodeFinder())->findInstanceOf(
				$this->parser('currentPhpVersionRichParser')->parseFile((string) $file),
				Class_::class,
			) as $class) {
				$name = DeclaredNames::ofClass($class);
				if ($name !== null) {
					$names[$name] = true;
				}
			}
		}

		ksort($names, SORT_STRING);

		return array_keys($names);
	}

	/**
	 * @param mixed $value
	 * @param array<string, string> $roots
	 * @return mixed
	 */
	private static function relativized($value, array $roots)
	{
		if (is_string($value)) {
			return strtr($value, $roots);
		}

		if (!is_array($value)) {
			return $value;
		}

		$relativized = [];
		foreach ($value as $key => $item) {
			$relativized[is_string($key) ? strtr($key, $roots) : $key] = self::relativized($item, $roots);
		}

		return $relativized;
	}

	private static function real(string $path): string
	{
		$real = realpath($path);
		self::assertNotFalse($real);

		return $real;
	}

	private function parser(string $service): Parser
	{
		$parser = self::getContainer()->getService($service);
		self::assertInstanceOf(Parser::class, $parser);

		return $parser;
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/renderFactsSnapshot.neon'];
	}

}
