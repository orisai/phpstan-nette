<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Tracing;

use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Component\Tracing\Fixtures\ConstructedOnce;
use function assert;
use function dirname;
use function gc_collect_cycles;
use function spl_object_id;

final class ConstructionSummaryTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 3) . '/Fixtures/Component/phpstan-test.neon'];
	}

	// A freed object's id goes to an object created later: nodes are created until every id freed is taken again (a run
	// of new ids), and each is summarised as its own body, none as the construction script.
	public function testANodeTakingTheIdOfTheConstructionScriptGetsItsOwnSummary(): void
	{
		$tracer = self::getContainer()->getService('orisai.nette.component.attachmentTracer');
		assert($tracer instanceof AttachmentTracer);
		$summaries = self::getContainer()->getService('orisai.trace.methodSummaries');
		assert($summaries instanceof MethodSummaries);
		$reflectionProvider = self::getContainer()->getByType(ReflectionProvider::class);

		$tracer->construction($reflectionProvider->getClass(ConstructedOnce::class));
		gc_collect_cycles();

		$name = new Identifier('probe');
		$nodes = [];
		$top = 0;
		$fresh = 0;
		while ($fresh < 1_000) {
			$nodes[] = $node = new ClassMethod($name, ['stmts' => []]);
			$id = spl_object_id($node);
			$fresh = $id === $top + 1 ? $fresh + 1 : 0;
			$top = $id > $top ? $id : $top;
		}

		$stale = 0;
		foreach ($nodes as $node) {
			if ($summaries->of($node)->getProgram() !== []) {
				$stale++;
			}
		}

		self::assertSame(0, $stale);
	}

}
