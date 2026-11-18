<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use Nette\Utils\Finder;
use Nette\Utils\Json;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\MutationFact;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderWalk;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LocatedMailerLocator;
use function array_keys;
use function basename;
use function dirname;
use function implode;
use function is_string;
use function ksort;
use function realpath;
use function sort;
use function sprintf;
use function str_replace;
use const SORT_STRING;

/**
 * The views, mutations, setFile() targets and discovery candidates the class-wide walk classifies by lifecycle phase,
 * against those read off where the traced paths run them, over every class of the render facts corpora.
 *
 * @group latte31
 * @group nette33
 * @group componentModel4
 */
final class LifecycleParityTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const FIXTURES = 'Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\';

	private const Corpora = [
		'app' => [__DIR__ . '/Fixtures/App', __DIR__ . '/Fixtures/presenter-mapping-container-loader.php'],
		'fleet' => [__DIR__ . '/Fixtures/Fleet', __DIR__ . '/Fixtures/fleet-mapping-container-loader.php'],
		'latteForms' => [__DIR__ . '/../../LatteForms/Fixtures', null],
	];

	// Each difference is decided by a ruling or pinned by a runtime test; the part named differs, and the text the
	// assertion prints says how.
	private const DIFFERENCES = [
		// the constructor and the inject methods run before run() sets the view (LifecycleStepsParityTest): a view
		// written there has no effect; the file an inject method sets is what every action renders
		'App\\ConstructorViewPresenter' => ['setFiles', 'mutations', 'views', 'discovery'],
		// a signal handler runs on some requests only (ruling 2026-11-15: conditional means maybe), so its setFile()
		// suppresses nothing
		'App\\ControlSetFilePhaseFixture' => ['setFiles', 'discovery'],
		// createTemplate() is its own step, before the lifecycle steps reading the template, not the render or an
		// unknown time
		'App\\DiscoveryFallbackDerivedControl' => ['setFiles', 'mutations'],
		'App\\DiscoveryFallbackMissingControl' => ['setFiles', 'mutations'],
		'App\\DiscoveryFallbackSharedControl' => ['setFiles', 'mutations'],
		'App\\DiscoveryLegacyPathControl' => ['setFiles', 'mutations'],
		'App\\DiscoveryPropertyNameControl' => ['setFiles', 'mutations'],
		'App\\DiscoveryPropertyNameNullControl' => ['setFiles', 'mutations'],
		'App\\DiscoveryTemplatesPathControl' => ['setFiles', 'mutations'],
		'App\\FixtureFallbackControlBase' => ['setFiles', 'mutations'],
		'App\\FixtureFallbackMissingControlBase' => ['setFiles', 'mutations'],
		'App\\FixtureLegacyPathControlBase' => ['setFiles', 'mutations'],
		'App\\FixturePropertyNameControlBase' => ['setFiles', 'mutations'],
		'App\\FixtureTemplatesPathControlBase' => ['setFiles', 'mutations'],
		'App\\ParentCreateTemplateConventionFixture' => ['setFiles', 'mutations'],
		'App\\Precision\\CreateTemplateCallsControl' => ['setFiles', 'mutations'],
		'App\\Precision\\PrecisionAttachmentsControl' => ['setFiles', 'mutations'],
		'App\\Precision\\PrecisionContentControl' => ['setFiles', 'mutations'],
		// a form callback runs on some requests only (conditional means maybe); the closure the form factory stores
		// also runs where it is stored, at a time nothing proves
		'App\\FormCallbackViewPresenter' => ['mutations', 'views'],
		// afterRender() is a step of its own; every path overwrites the views written before it, so only the last
		// one is sent (ViewMutationParityTest: last write wins; ruling 2026-11-18: the written view is reached from
		// the path writing it)
		'App\\LifecycleViewsPresenter' => ['mutations', 'views', 'discovery'],
		// the signal after the action may overwrite the view the action writes
		'App\\OverwriteOrderViewPresenter' => ['views'],
		// the trace reads the setFile() of a template a helper returns, which the walk did not
		'App\\Precision\\PrecisionIdentityControl' => ['discovery'],
		// every action is traced individually (ruling 2026-11-18): the file a private helper sets belongs to the
		// action calling it, not to every view
		'App\\Precision\\PrecisionNeverPresenter' => ['discovery'],
		// shutdown() is a step of its own
		'App\\PublicShutdownHelperViewPresenter' => ['mutations'],
		'App\\ShutdownOnlyViewPresenter' => ['mutations'],
		// shutdown() is a step of its own, and the file it sets is the one the response renders
		// (SetFileParityTest::testSetFileInShutdownStillMutatesTheResponseTemplate)
		'App\\SetFilePhasePresenter' => ['setFiles', 'mutations', 'discovery'],
		// beforeRender() writes the view on every path; the write in shutdown() does not lower it (ruling
		// 2026-11-18: what the trace proves is certain)
		'App\\TwoPhaseHelperViewPresenter' => ['views'],
		// a class that is no Control has no render step: its render() is a method called from outside
		'Fleet\\FleetFallback01Control' => ['setFiles', 'mutations'],
		'Fleet\\FleetFallback02Control' => ['setFiles', 'mutations'],
		'Fleet\\FleetFallback03Control' => ['setFiles', 'mutations'],
		'Fleet\\FleetFallback04Control' => ['setFiles', 'mutations'],
		'Fleet\\FleetFallback05Control' => ['setFiles', 'mutations'],
	];

	public function testTheTraceAgreesWithTheWalkButForTheListedDifferences(): void
	{
		$roots = [];
		foreach (self::Corpora as [$directory]) {
			$roots[] = self::real($directory);
		}

		$differences = [];
		foreach (self::Corpora as [$directory, $loader]) {
			$root = self::real($directory);
			$walk = new PhpRenderWalk(
				self::createReflectionProvider(),
				new MethodSummaries($this->parser('currentPhpVersionRichParser'), $this->parser('php8Parser'), $roots),
				$roots,
				new TemplateFactoryDefaultResolver(null),
				new DiscoveryResolver($loader, [], dirname($root)),
				null,
				[],
				[new LocatedMailerLocator()],
			);
			$traced = $walk->withLifecycleFromTrace();
			foreach ($this->classNames($root) as $className) {
				$old = self::described($walk->factsFor($className));
				$new = self::described($traced->factsFor($className));
				foreach ($old as $part => $value) {
					if ($value !== $new[$part]) {
						$differences[$className][$part] = $value . ' -> ' . $new[$part];
					}
				}
			}
		}

		ksort($differences, SORT_STRING);
		$parts = [];
		foreach ($differences as $className => $differing) {
			$parts[str_replace(self::FIXTURES, '', $className)] = array_keys($differing);
		}

		$expected = self::DIFFERENCES;
		ksort($expected, SORT_STRING);
		ksort($parts, SORT_STRING);
		self::assertSame($expected, $parts, Json::encode($differences, Json::PRETTY));
	}

	/**
	 * @return array{setFiles: string, mutations: string, views: string, open: string, discovery: string}
	 */
	private static function described(PhpRenderFacts $facts): array
	{
		$setFiles = [];
		foreach ($facts->getSetFileTargets() as $target) {
			$setFiles[] = sprintf(
				'%s:%d %s %s %s %s',
				basename($target->getSite()['file']),
				$target->getSite()['line'],
				$target->getKind(),
				self::path($target->getPath()),
				$target->getCertainty(),
				$target->getPhase(),
			);
		}

		$mutations = [];
		foreach ($facts->getMutations() as $mutation) {
			$mutations[] = self::mutation($mutation);
		}

		sort($mutations, SORT_STRING);
		$views = [];
		foreach ($facts->getViews() as $view) {
			$sources = [];
			foreach ($view->getSources() as $source) {
				$sources[] = is_string($source) ? $source : $source->getKind() . '@' . $source->getLine();
			}

			$views[] = $view->getName() . ' ' . $view->getCertainty() . ' (' . implode(', ', $sources) . ')';
		}

		$discovery = [];
		$fact = $facts->getDiscovery();
		if ($fact !== null) {
			foreach ($fact->getViewCandidates() as $view => $candidates) {
				$described = [];
				foreach ($candidates as $candidate) {
					$data = $candidate->toArray();
					$data['path'] = basename($data['path']);
					$described[] = Json::encode($data);
				}

				$discovery[] = $view . ': ' . implode(' ', $described);
			}

			foreach ($fact->getOpaques() as $opaque) {
				$discovery[] = 'opaque ' . $opaque['reason'];
			}
		}

		return [
			'setFiles' => implode('; ', $setFiles),
			'mutations' => implode('; ', $mutations),
			'views' => implode('; ', $views),
			'open' => $facts->hasOpenViewSet() ? 'open' : 'closed',
			'discovery' => implode('; ', $discovery),
		];
	}

	private static function mutation(MutationFact $mutation): string
	{
		return sprintf(
			'%s(%s)@%d %s %s',
			$mutation->getKind(),
			self::path($mutation->getArgument()),
			$mutation->getLine(),
			$mutation->getPhase(),
			$mutation->getEffectiveness(),
		);
	}

	private static function path(?string $path): string
	{
		return $path === null ? '-' : basename($path);
	}

	/**
	 * @return list<string>
	 */
	private function classNames(string $root): array
	{
		$names = [];
		foreach (Finder::findFiles('*.php')->from($root) as $file) {
			require_once (string) $file;
			foreach ((new NodeFinder())->findInstanceOf(
				$this->parser('currentPhpVersionRichParser')->parseFile((string) $file),
				Class_::class,
			) as $class) {
				if ($class->namespacedName !== null) {
					$names[$class->namespacedName->toString()] = true;
				}
			}
		}

		ksort($names, SORT_STRING);

		return array_keys($names);
	}

	private static function real(string $path): string
	{
		$real = realpath($path);
		self::assertNotFalse($real);

		return str_replace('\\', '/', $real);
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
