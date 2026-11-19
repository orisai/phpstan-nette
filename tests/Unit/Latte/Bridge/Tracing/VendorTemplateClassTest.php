<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateClassFact;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\VendorBuiltTemplateControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\VendorTypedTemplateControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideBuildingBaseControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideTemplate;
use function array_map;
use function dirname;
use function realpath;

final class VendorTemplateClassTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testATemplateClassAVendorBaseDeclaresOrCreatesIsRecognisedByFollowingIt(): void
	{
		$typed = $this->walk()->factsFor(VendorTypedTemplateControl::class);
		$typedClass = $typed->getTemplateClass();
		self::assertNotNull($typedClass);
		self::assertSame(OutsideTemplate::class, $typedClass->getClassName());
		self::assertSame(
			[
				[OutsideTemplate::class, TemplateClassFact::CHANNEL_GENERIC_BINDING],
				[OutsideTemplate::class, TemplateClassFact::CHANNEL_NEW],
			],
			self::candidates($typed),
		);

		$built = $this->walk()->factsFor(VendorBuiltTemplateControl::class);
		$builtClass = $built->getTemplateClass();
		self::assertNotNull($builtClass);
		self::assertSame([OutsideTemplate::class, TemplateClassFact::CHANNEL_NEW], [
			$builtClass->getClassName(),
			$builtClass->getChannel(),
		]);
		self::assertSame(['fromVendorCreate' => true], array_map(
			static fn (array $registration): bool => $registration['always'],
			$built->getRenderContexts()[0]->getRegistrations('filter'),
		));
		self::assertContains(
			(string) (new ReflectionClass(OutsideBuildingBaseControl::class))->getFileName(),
			$built->getReadSet(),
		);
	}

	/**
	 * @return list<array{string, string}>
	 */
	private static function candidates(PhpRenderFacts $facts): array
	{
		$candidates = [];
		foreach ($facts->getTemplateClassCandidates() as $candidate) {
			$candidates[] = [$candidate->getClassName(), $candidate->getChannel()];
		}

		return $candidates;
	}

	private function walk(): RenderFactsAssembler
	{
		$appRoot = realpath(__DIR__ . '/../Fixtures/App');
		self::assertNotFalse($appRoot);

		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

		return new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries($parser),
			[$appRoot],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($appRoot)),
			ScopeValueTypers::create(self::getContainer()),
		);
	}

}
