<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderContextFact;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PhpParser\Error;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Opaque\Php8VendorControl;
use function array_map;
use function dirname;
use function realpath;
use function sort;
use function strpos;

/**
 * The project is analysed as PHP 7.4 while a vendor body it follows is PHP 8 code: it is read with the parser PHPStan
 * reads vendor code with, and a body no parser reads is one the trace does not read.
 */
final class ForeignParserTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAVendorBodyInNewerSyntaxIsFollowedWithThePhp8Parser(): void
	{
		$context = $this->context($this->parser('php8Parser'));

		self::assertSame([], $context->getOpenings());
		self::assertSame(['fromPhp8Vendor' => true], array_map(
			static fn (array $variable): bool => $variable['always'],
			$context->getVariables(),
		));
	}

	public function testABodyTheParserCannotReadIsOpaqueAndNeverCrashes(): void
	{
		$rich = $this->parser('currentPhpVersionRichParser');
		$rejecting = new class ($rich) implements Parser {

			private Parser $inner;

			public function __construct(Parser $inner)
			{
				$this->inner = $inner;
			}

			public function parseFile(string $file): array
			{
				if (strpos($file, '/Outside/') !== false) {
					// @phpstan-ignore phpstanApi.constructor (the exception PHPStan's parsers throw is what has to be met)
					throw new ParserErrorsException([new Error('Syntax error, unexpected T_STATIC')], $file);
				}

				return $this->inner->parseFile($file);
			}

			public function parseString(string $sourceCode): array
			{
				return $this->inner->parseString($sourceCode);
			}

		};

		$openings = [];
		foreach ($this->context($rejecting)->getOpenings() as $opening) {
			$openings[] = $opening['type'] . ':' . $opening['reason'];
		}

		sort($openings);
		self::assertSame(
			['filter:unread call', 'function:unread call', 'tag:unread call', 'variable:unread call'],
			$openings,
		);
	}

	public function testAFileWithASyntaxErrorHoldsNoBodies(): void
	{
		$summaries = new MethodSummaries($this->parser('currentPhpVersionRichParser'));
		$file = __DIR__ . '/../../../Tracing/Fixtures/broken-source.txt';

		self::assertSame([], $summaries->methodNodesByLine($file));
		self::assertNull($summaries->methodNode($file, 5, 'render', 'Broken'));
		self::assertNull($summaries->scriptNode($file));
	}

	private function context(Parser $foreignParser): RenderContextFact
	{
		$appRoot = realpath(__DIR__ . '/../Fixtures/App');
		self::assertNotFalse($appRoot);

		$walk = new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries(
				$this->parser('currentPhpVersionRichParser'),
				$foreignParser,
				[$appRoot],
			),
			[$appRoot],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($appRoot)),
			ScopeValueTypers::create(self::getContainer()),
		);
		$contexts = $walk->factsFor(Php8VendorControl::class)->getRenderContexts();
		self::assertCount(1, $contexts);

		return $contexts[0];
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
		return [__DIR__ . '/php74.neon'];
	}

}
