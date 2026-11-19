<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing;

use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionProperty;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_key_first;

final class SharedMethodSummariesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testEveryTracingConsumerReadsTheOneServiceOfTheProcess(): void
	{
		$container = self::getContainer();
		$summaries = $container->getService('orisai.nette.tracing.methodSummaries');
		self::assertInstanceOf(MethodSummaries::class, $summaries);

		$walk = $container->getService('latteRenderFactsAssembler');
		self::assertInstanceOf(RenderFactsAssembler::class, $walk);
		$property = new ReflectionProperty(RenderFactsAssembler::class, 'summaries');
		$property->setAccessible(true);
		self::assertSame($summaries, $property->getValue($walk));
	}

	public function testABodyIsSummarisedOnce(): void
	{
		$summaries = self::getContainer()->getService('orisai.nette.tracing.methodSummaries');
		self::assertInstanceOf(MethodSummaries::class, $summaries);

		$node = $summaries->methodNodesByLine(__DIR__ . '/Fixtures/ComposerBase.php');
		self::assertNotSame([], $node);
		$first = $node[array_key_first($node)];
		self::assertSame($summaries->of($first), $summaries->of($first));
		self::assertSame($node, $summaries->methodNodesByLine(__DIR__ . '/Fixtures/ComposerBase.php'));
	}

	public function testAReleaseForgetsTheSummariesAndKeepsTheParseWithinTheLimits(): void
	{
		$summaries = self::getContainer()->getService('orisai.nette.tracing.methodSummaries');
		self::assertInstanceOf(MethodSummaries::class, $summaries);

		$nodes = $summaries->methodNodesByLine(__DIR__ . '/Fixtures/ComposerBase.php');
		self::assertNotSame([], $nodes);
		$first = $nodes[array_key_first($nodes)];
		$summary = $summaries->of($first);
		$summaries->release();

		self::assertSame($nodes, $summaries->methodNodesByLine(__DIR__ . '/Fixtures/ComposerBase.php'));
		self::assertNotSame($summary, $summaries->of($first));
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/sharedSummaries.neon'];
	}

}
