<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\Type;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\LocatedMailerLocator;
use Throwable;
use function array_keys;
use function array_merge;
use function array_unique;
use function count;
use function dirname;
use function end;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function json_encode;
use function ksort;
use function realpath;
use function sprintf;
use const SORT_STRING;

// The render facts of the corpora with template values typed by the scope-free typer and by PHPStan's scope: every
// value the scope types narrower is expected, a wider or incompatible one is listed for review, and nothing but the
// value types and the read set may differ.
/**
 * @group latte31
 * @group nette33
 * @group componentModel4
 */
final class ScopeValueTypingComparisonTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const Corpora = [
		'app' => [__DIR__ . '/../Fixtures/App', __DIR__ . '/../Fixtures/presenter-mapping-container-loader.php'],
		'fleet' => [__DIR__ . '/../Fixtures/Fleet', __DIR__ . '/../Fixtures/fleet-mapping-container-loader.php'],
		'latteForms' => [__DIR__ . '/../../../LatteForms/Fixtures', null],
	];

	/** @var list<string> */
	private static array $reviewed = [];

	public function testScopeTypesAreNeverWiderThanTheScopeFreeTypes(): void
	{
		$roots = [];
		foreach (self::Corpora as [$directory]) {
			$roots[] = self::real($directory);
		}

		$classes = [];
		$report = [];
		$unexpected = [];
		foreach (self::Corpora as $corpus => [$directory, $loader]) {
			$root = self::real($directory);
			$old = $this->walk($roots, $loader, $root, false);
			$new = $this->walk($roots, $loader, $root, true);
			foreach ($this->classNames($root) as $className) {
				$differences = [];
				self::diff(
					$old->factsFor($className)->toArray(),
					$new->factsFor($className)->toArray(),
					[],
					$differences,
				);
				foreach ($differences as [$path, $before, $after]) {
					$class = $this->classify($path, $before, $after);
					$classes[$class] = ($classes[$class] ?? 0) + 1;
					$line = sprintf(
						'%s %s %s: %s -> %s',
						$class,
						$className,
						implode('/', $path),
						self::show($before),
						self::show($after),
					);
					$report[$class][] = $line;
					if (
						!in_array($class, ['equal', 'narrower', 'read set'], true)
						&& !in_array($className . ' ' . implode('/', $path), self::$reviewed, true)
					) {
						$unexpected[] = $corpus . ': ' . $line;
					}
				}
			}
		}

		ksort($classes, SORT_STRING);
		$lines = [];
		foreach ($classes as $class => $count) {
			$lines[] = sprintf('%s: %d', $class, $count);
		}

		foreach ($report as $class => $entries) {
			$lines[] = '';
			$lines[] = '== ' . $class;
			foreach ($entries as $entry) {
				$lines[] = $entry;
			}
		}

		FileSystem::write(dirname(__DIR__, 5) . '/var/scope-value-comparison.txt', implode("\n", $lines) . "\n");
		self::assertSame([], $unexpected);
	}

	/**
	 * @param list<string> $roots
	 */
	private function walk(array $roots, ?string $loader, string $root, bool $scope): RenderFactsAssembler
	{
		return new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries($this->parser('currentPhpVersionRichParser'), $this->parser('php8Parser'), $roots),
			$roots,
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver($loader, [], dirname($root)),
			null,
			[],
			[new LocatedMailerLocator()],
			null,
			$scope ? ScopeValueTypers::create(self::getContainer()) : null,
		);
	}

	/**
	 * @param mixed $before
	 * @param mixed $after
	 * @param list<string|int> $path
	 * @param list<array{list<string|int>, mixed, mixed}> $differences
	 */
	private static function diff($before, $after, array $path, array &$differences): void
	{
		if ($before === $after) {
			return;
		}

		if (!is_array($before) || !is_array($after) || end($path) === 'readSet') {
			$differences[] = [$path, $before, $after];

			return;
		}

		foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
			self::diff($before[$key] ?? null, $after[$key] ?? null, [...$path, $key], $differences);
		}
	}

	/**
	 * @param list<string|int> $path
	 * @param mixed $before
	 * @param mixed $after
	 */
	private function classify(array $path, $before, $after): string
	{
		if (in_array('readSet', $path, true)) {
			return 'read set';
		}

		if (!in_array(end($path), ['type', 'typeString'], true) || !is_string($before) || !is_string($after)) {
			return 'other';
		}

		$old = $this->type($before);
		$new = $this->type($after);
		if ($old === null || $new === null) {
			return 'unparsable';
		}

		$oldContainsNew = $old->isSuperTypeOf($new);
		$newContainsOld = $new->isSuperTypeOf($old);
		if ($oldContainsNew->yes() && $newContainsOld->yes()) {
			return 'equal';
		}

		if ($oldContainsNew->yes()) {
			return 'narrower';
		}

		return $newContainsOld->yes() ? 'wider' : 'incompatible';
	}

	private function type(string $description): ?Type
	{
		try {
			return self::getContainer()->getByType(TypeStringResolver::class)->resolve($description);
		} catch (Throwable $e) {
			return null;
		}
	}

	/**
	 * @param mixed $value
	 */
	private static function show($value): string
	{
		if (is_array($value)) {
			return 'array(' . count($value) . ')';
		}

		return is_string($value) ? $value : (string) json_encode($value);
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
		return [__DIR__ . '/../renderFactsSnapshot.neon'];
	}

}
