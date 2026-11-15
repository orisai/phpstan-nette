<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderWalk;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths\FollowedGridControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\FollowedGridReplica;
use function array_map;
use function dirname;
use function realpath;

final class RenderContextTracerTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAVendorBodyIsNotEnteredUnlessTheFollowTableNamesIt(): void
	{
		self::assertSame([], $this->walk([])->factsFor(FollowedGridControl::class)->getRenderContexts());

		self::assertSame(
			[
				[
					'label' => FollowedGridReplica::class . '::render()',
					'file' => 'Outside/grid.latte',
					'filters' => ['cell' => true, 'vendorBuilt' => true],
				],
			],
			self::describe($this->walk([[FollowedGridReplica::class, 'render']])->factsFor(FollowedGridControl::class)),
		);
	}

	/**
	 * @return list<array{label: string, file: string|null, filters: array<string, bool>}>
	 */
	private static function describe(PhpRenderFacts $facts): array
	{
		return array_map(
			static fn ($context): array => [
				'label' => $context->getLabel(),
				'file' => $context->getFile(),
				'filters' => array_map(
					static fn (array $registration): bool => $registration['always'],
					$context->getRegistrations('filter'),
				),
			],
			$facts->getRenderContexts(),
		);
	}

	/**
	 * @param list<array{string, string}> $follow
	 */
	private function walk(array $follow): PhpRenderWalk
	{
		$appRoot = realpath(__DIR__ . '/../Fixtures/App');
		self::assertNotFalse($appRoot);

		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

		return new PhpRenderWalk(
			self::createReflectionProvider(),
			$parser,
			[$appRoot],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($appRoot)),
			null,
			[],
			$follow,
		);
	}

}
