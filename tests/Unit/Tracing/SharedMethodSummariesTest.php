<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing;

use OriPhpstan\Nette\Latte\Bridge\PhpRenderWalk;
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

		$walk = $container->getService('lattePhpRenderWalk');
		self::assertInstanceOf(PhpRenderWalk::class, $walk);
		$property = new ReflectionProperty(PhpRenderWalk::class, 'summaries');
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

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/sharedSummaries.neon'];
	}

}
