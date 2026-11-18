<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use Nette\Utils\Finder;
use Nette\Utils\Json;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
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
use function dirname;
use function file_put_contents;
use function getenv;
use function ksort;
use function realpath;
use function str_replace;
use const SORT_STRING;

/**
 * The render facts with the signal wiring and the actions the walk gives the trace, against those with the wiring a
 * per-body pass collects and the actions methods and template files give, over every class of the corpora.
 *
 * @group latte31
 * @group nette33
 * @group componentModel4
 */
final class SignalWiringParityTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const FIXTURES = 'Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Bridge\\Fixtures\\';

	private const Corpora = [
		'app' => [__DIR__ . '/Fixtures/App', __DIR__ . '/Fixtures/presenter-mapping-container-loader.php'],
		'fleet' => [__DIR__ . '/Fixtures/Fleet', __DIR__ . '/Fixtures/fleet-mapping-container-loader.php'],
		'latteForms' => [__DIR__ . '/../../LatteForms/Fixtures', null],
	];

	// The wiring the pass collects is the walk's on every class but one reached only through a body no path runs.
	// Every other difference comes from the actions: a literal view
	// a setView(), changeAction() or switch() writes is no action of its own (ruling 2026-11-18), a presenter no
	// method or template names an action of runs its lifecycle for an action nothing names, and the existence set
	// keeps only the probes the facts read (no candidate probes of the views the walk added as actions).
	private const DIFFERENCES = [
		// probes only
		'App\\BranchFilesPresenter' => ['discovery'],
		'App\\DiscoverySetFileActionPresenter' => ['discovery'],
		'App\\DiscoverySetFileBeforeRenderPresenter' => ['discovery'],
		'App\\DiscoverySetFileOpaquePresenter' => ['discovery'],
		'App\\DiscoveryStoreActionPresenter' => ['discovery'],
		// the views written in the constructor, an inject method, before afterRender() or in shutdown() are no actions
		'App\\ConstructorViewPresenter' => ['discovery', 'renderContexts'],
		'App\\LifecycleViewsPresenter' => ['discovery', 'renderContexts'],
		'App\\ShutdownOnlyViewPresenter' => ['discovery', 'renderContexts', 'lifecycleTraced'],
		// switch('fourth') is reached from renderThird() only
		'App\\SwitchViewsPresenter' => ['renderContexts'],
		// final is written by a signal only, which not every request runs (ruling 2026-11-15)
		'App\\OverwriteOrderViewPresenter' => ['views', 'discovery', 'renderContexts'],
		// no action is named: the written views are reached from the path of an action nothing names, which is no
		// known action, so the class is not taken as one whose lifecycle says what it renders
		'App\\FormCallbackViewPresenter' => ['renderContexts', 'lifecycleTraced'],
		'App\\PublicShutdownHelperViewPresenter' => ['renderContexts', 'lifecycleTraced'],
		'App\\TwoPhaseHelperViewPresenter' => ['renderContexts', 'lifecycleTraced'],
		// the overridden createComponentReplacedForm() no path calls wires nothing (ruling 2026-11-18: code that is
		// never called is not traced): the public callback is one called from outside
		'App\\WiringPresenter' => ['views', 'mutations', 'renderContexts', 'renderTargetOpeners'],
	];

	public function testThePassAgreesWithTheWalkButForTheListedDifferences(): void
	{
		$roots = [];
		foreach (self::Corpora as [$directory]) {
			$roots[] = self::real($directory);
		}

		$differences = [];
		$parts = [];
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
			$queues = $walk->withSignalQueues();
			foreach ($this->classNames($root) as $className) {
				$old = $queues->factsFor($className)->toArray();
				$new = $walk->factsFor($className)->toArray();
				foreach ($old as $part => $value) {
					if ($value !== $new[$part]) {
						$differences[$className][$part] = ['old' => $value, 'new' => $new[$part]];
						$parts[str_replace(self::FIXTURES, '', $className)][] = $part;
					}
				}
			}
		}

		ksort($differences, SORT_STRING);
		ksort($parts, SORT_STRING);
		$dump = getenv('WIRING_PARITY_DUMP');
		if ($dump !== false) {
			file_put_contents($dump, Json::encode($differences, Json::PRETTY));
		}

		$expected = self::DIFFERENCES;
		ksort($expected, SORT_STRING);
		self::assertSame($expected, $parts);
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
