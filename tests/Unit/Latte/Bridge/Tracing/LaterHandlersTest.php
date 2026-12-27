<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Later\HandlingPresenter;
use function dirname;
use function ksort;
use function realpath;

/** Handlers a presenter hands to grids leave certain what its actions assign and where they end. */
final class LaterHandlersTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testKeptHandlersLeaveThePresentersOwnPathsAsTheyAre(): void
	{
		$root = realpath(__DIR__ . '/../Fixtures/Later');
		self::assertNotFalse($root);

		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		$assembler = new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries($parser),
			[$root],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($root)),
			ScopeValueTypers::create(self::getContainer()),
		);

		$pages = 0;
		foreach ($assembler->factsFor(HandlingPresenter::class)->getRenderContexts() as $context) {
			self::assertStringNotContainsString('signOut', $context->getLabel(), 'the action redirects');
			self::assertSame([], $context->getOpenings(), $context->getLabel());
			$always = [];
			foreach ($context->getVariables() as $name => $variable) {
				$always[$name] = $variable['always'];
			}

			ksort($always);
			self::assertSame(
				['menu' => true, 'message' => false, 'page' => true, 'started' => true],
				$always,
				$context->getLabel(),
			);
			$pages++;
		}

		self::assertSame(25, $pages);
		self::assertLessThanOrEqual(3_200, $assembler->getBodiesEntered(), 'paths entering a body');
	}

}
