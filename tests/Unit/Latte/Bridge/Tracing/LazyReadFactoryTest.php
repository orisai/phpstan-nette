<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing\Fixtures\LazyRead\LazyReadPresenter;
use function assert;
use function dirname;
use function realpath;

// A lazy read of a child the path does not hold yet runs its factory there, once: what the factory does to the
// renderer's template is done on the paths reading the child before the render. A direct call of the factory runs its
// body as any call does.
final class LazyReadFactoryTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAFactoryRunsWhereThePathReadsItsChild(): void
	{
		$contexts = [];
		foreach (self::assembler()->factsFor(LazyReadPresenter::class)->getRenderContexts() as $context) {
			$variables = [];
			foreach ($context->getVariables() as $name => $variable) {
				$variables[$name] = [$variable['always'], $variable['reason']];
			}

			$filters = [];
			foreach ($context->toArray()['filters'] as $name => $filter) {
				$filters[$name] = [$filter['always'], $filter['reason']];
			}

			$contexts[$context->getView() ?? ''] = [$variables, $filters];
		}

		$presenter = LazyReadPresenter::class;
		$signal = "in a signal of the component grid of $presenter, which not every request runs";
		$wired = "in a callback $presenter wires, which not every request runs";
		$conditional = "conditionally in $presenter::actionMaybe()";
		self::assertSame(
			[
				'none' => [
					['fromFactory' => [false, $signal], 'reloaded' => [false, $wired]],
					['fromFactory' => [false, $signal]],
				],
				'read' => [
					['fromFactory' => [true, null], 'reloaded' => [false, $wired]],
					['fromFactory' => [true, null]],
				],
				'maybe' => [
					['fromFactory' => [false, $conditional], 'reloaded' => [false, $wired]],
					['fromFactory' => [false, $conditional]],
				],
				'twice' => [
					['fromFactory' => [true, null], 'reloaded' => [false, $wired]],
					['fromFactory' => [true, null]],
				],
				'direct' => [
					['fromFactory' => [true, null], 'reloaded' => [false, $wired]],
					['fromFactory' => [true, null]],
				],
				'directThenRead' => [
					['fromFactory' => [true, null], 'reloaded' => [false, $wired]],
					['fromFactory' => [true, null]],
				],
			],
			$contexts,
		);
	}

	private static function assembler(): RenderFactsAssembler
	{
		$root = realpath(__DIR__ . '/Fixtures/LazyRead');
		self::assertNotFalse($root);
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);

		return new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries($parser),
			[$root],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($root)),
			ScopeValueTypers::create(self::getContainer()),
		);
	}

}
