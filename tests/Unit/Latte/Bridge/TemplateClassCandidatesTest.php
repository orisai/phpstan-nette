<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateClassFact;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Candidates\CandidatesOddStatementsControl;
use function array_map;
use function dirname;
use function realpath;

final class TemplateClassCandidatesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAClassConstantArgumentAndStaticCallsOfNoTemplateClassAreNoCandidates(): void
	{
		$facts = $this->walk()->factsFor(CandidatesOddStatementsControl::class);

		self::assertSame([], array_map(
			static fn (TemplateClassFact $candidate): array => [$candidate->getChannel(), $candidate->getClassName()],
			$facts->getTemplateClassCandidates(),
		));
	}

	private function walk(): RenderFactsAssembler
	{
		$root = realpath(__DIR__ . '/Fixtures/Candidates');
		self::assertNotFalse($root);

		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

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
