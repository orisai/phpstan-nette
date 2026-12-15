<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark;

use LogicException;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\DependencyInjection\Container;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ReflectionProvider;
use Tally\Attribute\Before;
use Tally\Attribute\DataProvider;
use Tally\Attribute\ExpectedFor;
use Tally\Attribute\Warmup;
use Tally\ScratchDirectory;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths\StressPresenter;
use function assert;
use function count;
use function dirname;
use function preg_match;
use function realpath;
use function sort;
use function str_replace;
use function strlen;
use function strncmp;
use function substr;

/**
 * The render walk of the tracing core (RenderFactsAssembler over RenderContextTracer) per class of a fixture set, without
 * scope analysis: what Latte composes for each renderer. The warm-up call walks the same classes with a walk of its
 * own, so the counted call starts with the files parsed and their classes reflected, and counts the composition.
 */
final class RenderWalkBench
{

	private const FIXTURES = __DIR__ . '/../Unit/Latte/Bridge/Fixtures';

	private const NAMESPACE = 'Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures';

	/** Fixtures of single tests, kept out of the corpus. */
	private const OUTSIDE_CORPUS = 'EdgesModule/';

	private ScratchDirectory $scratch;

	private ReflectionProvider $reflectionProvider;

	private Container $container;

	private Parser $parser;

	private string $root;

	/** @var list<string> */
	private array $classes = [];

	public function __construct(ScratchDirectory $scratch)
	{
		$this->scratch = $scratch;
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function sets(): iterable
	{
		yield 'App' => ['App'];
		yield 'Fleet' => ['Fleet'];
		yield 'StressPresenter' => ['StressPresenter'];
	}

	#[Before]
	public function boot(string $set): void
	{
		$container = BenchProject::boot($this->scratch, 'L')->getContainer();
		$this->container = $container;
		$this->reflectionProvider = $container->getByType(ReflectionProvider::class);
		$parser = $container->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$this->parser = $parser;

		if ($set === 'StressPresenter') {
			$this->root = (string) realpath(self::FIXTURES . '/App');
			$this->classes = [StressPresenter::class];

			return;
		}

		$this->root = (string) realpath(self::FIXTURES . '/' . $set);
		$this->classes = self::classesIn($this->root, $set);
		if ($this->classes === []) {
			throw new LogicException('No class in ' . $this->root . '.');
		}
	}

	#[DataProvider('sets')]
	#[Warmup(1)]
	#[ExpectedFor(dataSet: 'App', instructions: '6.544B', cycles: '8.114B', memory: '38.39MiB')]
	#[ExpectedFor(dataSet: 'Fleet', instructions: '1.207B', cycles: '1.512B', memory: '8.099MiB')]
	#[ExpectedFor(dataSet: 'StressPresenter', instructions: '25.23B', cycles: '30.47B', memory: '196.7MiB')]
	public function benchWalk(string $set): int
	{
		$walk = new RenderFactsAssembler(
			$this->reflectionProvider,
			new MethodSummaries($this->parser),
			[$this->root],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($this->root)),
			ScopeValueTypers::create($this->container),
		);

		$contexts = 0;
		foreach ($this->classes as $class) {
			$contexts += count($walk->factsFor($class)->getRenderContexts());
		}

		return $contexts;
	}

	/**
	 * @return list<string>
	 */
	private static function classesIn(string $root, string $set): array
	{
		$classes = [];
		foreach (Finder::findFiles('*.php')->from($root) as $file) {
			$relative = substr((string) $file, strlen($root) + 1, -4);
			if (strncmp($relative, self::OUTSIDE_CORPUS, strlen(self::OUTSIDE_CORPUS)) === 0) {
				continue;
			}

			$class = self::NAMESPACE . '\\' . $set . '\\' . str_replace('/', '\\', $relative);
			if ($class === StressPresenter::class) {
				continue;
			}

			if (preg_match('~^(?:final |abstract )?class \w+~m', FileSystem::read((string) $file)) !== 1) {
				continue;
			}

			$classes[] = $class;
		}

		sort($classes);

		return $classes;
	}

}
