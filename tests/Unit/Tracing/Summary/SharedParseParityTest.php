<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Summary;

use Nette\Utils\Finder;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_keys;
use function count;
use function dirname;
use function ksort;
use function realpath;
use const SORT_STRING;

final class SharedParseParityTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const Corpora = [
		__DIR__ . '/../../Latte/Bridge/Fixtures/App',
		__DIR__ . '/../../Latte/Bridge/Fixtures/Fleet',
	];

	public function testTheWiredSummariesComputeTheRenderFactsOfOwnParses(): void
	{
		$roots = [];
		foreach (self::Corpora as $corpus) {
			$root = realpath($corpus);
			self::assertNotFalse($root);
			$roots[] = $root;
		}

		$own = new MethodSummaries($this->parser('currentPhpVersionRichParser'), $this->parser('php8Parser'), $roots);
		$wired = self::getContainer()->getService('orisai.trace.methodSummaries');
		self::assertInstanceOf(MethodSummaries::class, $wired);

		$classNames = $this->classNames($roots);
		self::assertGreaterThan(200, count($classNames));

		self::assertSame($this->hashes($own, $roots, $classNames), $this->hashes($wired, $roots, $classNames));
	}

	/**
	 * @param list<string> $roots
	 * @return list<string>
	 */
	private function classNames(array $roots): array
	{
		$names = [];
		foreach (Finder::findFiles('*.php')->from(...$roots) as $file) {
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
	 * @param list<string> $roots
	 * @param list<string> $classNames
	 * @return array<string, string>
	 */
	private function hashes(MethodSummaries $summaries, array $roots, array $classNames): array
	{
		$walk = new RenderFactsAssembler(
			self::createReflectionProvider(),
			$summaries,
			$roots,
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($roots[0])),
			ScopeValueTypers::create(self::getContainer()),
		);

		$hashes = [];
		foreach ($classNames as $className) {
			$hashes[$className] = $walk->factsFor($className)->getCanonicalHash();
		}

		return $hashes;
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
		return [__DIR__ . '/sharedParseParity.neon'];
	}

}
