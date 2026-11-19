<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use Nette\Application\UI\Template as UiTemplate;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\Pairing\PairingJudge;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateClassFact;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DefaultTemplateSurfaceDescendantControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SurfaceFloorControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\SurfaceFloorPresenter;
use function dirname;
use function realpath;

final class TemplateSurfaceFloorTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @return iterable<string, array{class-string}>
	 */
	public static function provideVendorSurfaceOnlyClasses(): iterable
	{
		yield 'control' => [SurfaceFloorControl::class];
		yield 'presenter' => [SurfaceFloorPresenter::class];
	}

	/**
	 * @param class-string $className
	 *
	 * @dataProvider provideVendorSurfaceOnlyClasses
	 */
	public function testVendorDeclaredSurfaceIsAFloorNotABinding(string $className): void
	{
		$facts = $this->factsFor($className);

		self::assertSame([], $facts->getTemplateClassCandidates());

		$templateClass = $facts->getTemplateClass();
		self::assertNotNull($templateClass);
		self::assertSame(UiTemplate::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_TEMPLATE_FLOOR, $templateClass->getChannel());

		$verdict = (new PairingJudge(self::createReflectionProvider()))->judge($facts);
		self::assertSame(UiTemplate::class, $verdict->getPrimaryClass());
		self::assertSame(TemplateClassFact::CHANNEL_TEMPLATE_FLOOR, $verdict->getPrimaryChannel());
		self::assertSame([], $verdict->getConflicts());
		self::assertSame([], $verdict->getOpaques());
	}

	// With the project root among the first-party paths (the %paths% default) the walk reaches the
	// vendor classes too, but their template surface stays the floor.

	/**
	 * @param class-string $className
	 *
	 * @dataProvider provideVendorSurfaceOnlyClasses
	 */
	public function testTheProjectRootAsFirstPartyKeepsTheVendorSurfaceAFloor(string $className): void
	{
		$facts = $this->factsFor($className, [dirname(__DIR__, 4)]);

		foreach ($facts->getTemplateClassCandidates() as $candidate) {
			self::assertNotSame(TemplateClassFact::CHANNEL_GENERIC_BINDING, $candidate->getChannel());
		}

		$templateClass = $facts->getTemplateClass();
		self::assertNotNull($templateClass);
		self::assertSame(UiTemplate::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_TEMPLATE_FLOOR, $templateClass->getChannel());
	}

	public function testNonVendorDeclaredSurfaceStaysABinding(): void
	{
		$facts = $this->factsFor(DefaultTemplateSurfaceDescendantControl::class);

		self::assertEquals(
			[new TemplateClassFact(
				DefaultTemplate::class,
				TemplateClassFact::CHANNEL_GENERIC_BINDING,
				Certainty::HAPPENS,
			)],
			$facts->getTemplateClassCandidates(),
		);

		$templateClass = $facts->getTemplateClass();
		self::assertNotNull($templateClass);
		self::assertSame(DefaultTemplate::class, $templateClass->getClassName());
		self::assertSame(TemplateClassFact::CHANNEL_GENERIC_BINDING, $templateClass->getChannel());
	}

	/**
	 * @param list<string> $extraFirstPartyPaths
	 */
	private function factsFor(string $className, array $extraFirstPartyPaths = []): PhpRenderFacts
	{
		$appRoot = realpath(__DIR__ . '/Fixtures/App');
		self::assertNotFalse($appRoot);

		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

		$walk = new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries($parser),
			[$appRoot, ...$extraFirstPartyPaths],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($appRoot)),
			ScopeValueTypers::create(self::getContainer()),
		);

		return $walk->factsFor($className);
	}

}
