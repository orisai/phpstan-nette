<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Component\Scope\PassedReadHandler;
use OriPhpstan\Nette\Latte\Parser\LatteRoutingParser;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\ExprHandlerRegistry;
use PHPStan\Parser\PathRoutingParser;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;
use ReflectionProperty;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;
use function sprintf;

final class PharServiceWiringTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const Resync = 'The %s service of PHPStan\'s conf/%s is not the one this library mirrors. Re-sync config/latte.neon and config/forms.neon'
		. ' (latteInnerAnalysisParser, latteInnerCacheStorage, latteInnerSourceLocatorFactory,'
		. ' the parsers the compile pipeline, the shared rich parse and Forms use)'
		. ' and docs/internals/phpstan-workarounds.md#service-replacements, then update this test.';

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-wiring.neon'];
	}

	/**
	 * @return iterable<string, array{string, string, array<string, mixed>}>
	 */
	public static function provideMirroredDefinitions(): iterable
	{
		yield 'defaultAnalysisParser' => ['parsers.neon', 'defaultAnalysisParser', [
			'factory' => '@pathRoutingParser',
			'autowired' => false,
		]];

		yield 'pathRoutingParser' => ['parsers.neon', 'pathRoutingParser', [
			'class' => PathRoutingParser::class,
			'arguments' => [
				'currentPhpVersionRichParser' => '@cachedRichParser',
				'currentPhpVersionSimpleParser' => '@cachedSimpleParser',
				'php8Parser' => '@cachedPhp8Parser',
				'singleReflectionFile' => '%singleReflectionFile%',
			],
			'autowired' => false,
		]];

		yield 'currentPhpVersionSimpleDirectParser' => ['parsers.neon', 'currentPhpVersionSimpleDirectParser', [
			'class' => 'PHPStan\Parser\SimpleParser',
			'arguments' => ['parser' => '@currentPhpVersionPhpParser'],
			'autowired' => false,
		]];

		yield 'currentPhpVersionRichParser' => ['parsers.neon', 'currentPhpVersionRichParser', [
			'class' => 'PHPStan\Parser\RichParser',
			'arguments' => ['parser' => '@currentPhpVersionPhpParser'],
			'autowired' => false,
		]];

		yield 'cachedRichParser' => ['parsers.neon', 'cachedRichParser', [
			'class' => 'PHPStan\Parser\CachedParser',
			'arguments' => [
				'originalParser' => '@currentPhpVersionRichParser',
				'cachedNodesByStringCountMax' => '%cache.nodesByStringCountMax%',
				'cachedSourceBytesMax' => '%cache.nodesByStringSourceBytesMax%',
			],
			'autowired' => false,
		]];

		yield 'php8Parser' => ['parsers.neon', 'php8Parser', [
			'class' => 'PHPStan\Parser\SimpleParser',
			'arguments' => ['parser' => '@php8PhpParser'],
			'autowired' => false,
		]];

		yield 'cachedPhp8Parser' => ['parsers.neon', 'cachedPhp8Parser', [
			'class' => 'PHPStan\Parser\CachedParser',
			'arguments' => [
				'originalParser' => '@php8Parser',
				'cachedNodesByStringCountMax' => '%cache.nodesByStringCountMax%',
				'cachedSourceBytesMax' => '%cache.nodesByStringSourceBytesMax%',
			],
			'autowired' => false,
		]];

		yield 'cacheStorage' => ['services.neon', 'cacheStorage', [
			'class' => 'PHPStan\Cache\FileCacheStorage',
			'arguments' => ['directory' => '%tmpDir%/cache/PHPStan'],
			'autowired' => false,
		]];

		yield 'betterReflectionSourceLocator' => ['services.neon', 'betterReflectionSourceLocator', [
			'factory' => '@PHPStan\Reflection\BetterReflection\BetterReflectionSourceLocatorFactory::create',
			'autowired' => false,
		]];
	}

	/**
	 * @param array<string, mixed> $expected
	 *
	 * @dataProvider provideMirroredDefinitions
	 */
	public function testPharDefinitionIsTheMirroredOne(string $file, string $service, array $expected): void
	{
		$config = Neon::decode(FileSystem::read(self::pharRoot() . '/conf/' . $file));
		self::assertIsArray($config);
		self::assertIsArray($config['services']);

		self::assertSame($expected, $config['services'][$service] ?? null, sprintf(self::Resync, $service, $file));
	}

	public function testAnalysisParserDelegatesToThePathRoutingParser(): void
	{
		$container = self::getContainer();
		$parser = $container->getService('defaultAnalysisParser');
		self::assertInstanceOf(LatteRoutingParser::class, $parser);

		$pathRoutingParser = $container->getService('pathRoutingParser');
		self::assertInstanceOf(PathRoutingParser::class, $pathRoutingParser);

		$delegate = new ReflectionProperty(LatteRoutingParser::class, 'delegate');
		$delegate->setAccessible(true);

		self::assertSame(
			$pathRoutingParser,
			$delegate->getValue($parser),
			sprintf(self::Resync, 'defaultAnalysisParser', 'parsers.neon'),
		);
	}

	/** The first tagged handler supporting an expression handles it. */
	public function testTheHandlerOfPassedReadsStandsBeforeTheOnesItWraps(): void
	{
		foreach ([
			new ArrayDimFetch(new Variable('a'), new String_('b')),
			new MethodCall(new Variable('a'), 'b'),
			new StaticCall(new Name('A'), 'b'),
		] as $expr) {
			self::assertInstanceOf(
				PassedReadHandler::class,
				ExprHandlerRegistry::resolve($expr, self::getContainer()),
				'PHPStan picks the handlers in another order. Re-check the name of the service in config/component.neon and'
					. ' docs/internals/phpstan-workarounds.md#reads-already-passed.',
			);
		}
	}

	public function testFileTypeMapperStillAsksTheRoutingParserByClass(): void
	{
		$source = FileSystem::read(self::pharRoot() . '/src/Type/FileTypeMapper.php');
		$message = 'PHPStan\'s FileTypeMapper changed how it tells simplified-AST name-scope maps apart.'
			. ' Re-check SimplifiedAstNameScopeCache and docs/internals/phpstan-workarounds.md#service-replacements.';

		self::assertStringContainsString(
			'$this->phpParser instanceof PathRoutingParser && $this->phpParser->returnsSimplifiedAst($fileName)',
			$source,
			$message,
		);
		self::assertStringContainsString(
			"sprintf('ftm-%s%s', \$this->returnsSimplifiedAst(\$fileName) ? 'simplified-' : '', \$fileName)",
			$source,
			$message,
		);
		self::assertStringContainsString(
			'$this->cache->save($cacheKey, $variableCacheKey, [$nameScopeMap, $filesWithHashes]);',
			$source,
			$message,
		);
	}

	private static function pharRoot(): string
	{
		$fileName = (new ReflectionClass(PathRoutingParser::class))->getFileName();
		self::assertNotFalse($fileName);

		return dirname($fileName, 3);
	}

}
