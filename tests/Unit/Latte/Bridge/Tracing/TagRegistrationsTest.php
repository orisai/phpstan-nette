<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Tags\TagsMailer;
use function array_keys;
use function dirname;
use function implode;
use function realpath;
use function sort;

final class TagRegistrationsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testTagsInstalledOnAnEngineOfItsOwn(): void
	{
		$label = static fn (string $method): string => TagsMailer::class . '::' . $method . '()';
		$unreadable = '; open: tag:unreadable registration';
		$direct = InstalledVersionsGuard::satisfies('latte/latte', '^3.0')
			? ': base; open: filter:unread call, function:unread call, tag:unread call, variable:unread call'
			: ': base';
		self::assertSame([
			$label('direct') . $direct,
			$label('dynamicAddMacro') . ': ' . $unreadable,
			$label('dynamicClass') . ': ' . $unreadable,
			$label('dynamicMacroName') . ': ' . $unreadable,
			$label('inherited') . ': base, child',
			$label('inheritedDynamicMacroName') . ': ' . $unreadable,
			$label('otherStaticCalls') . ': own',
			$label('parentOfRoot') . ': ' . $unreadable,
			$label('unknownClass') . ': ' . $unreadable,
		], $this->described(TagsMailer::class));
	}

	/**
	 * @param class-string $class
	 * @return list<string>
	 */
	private function described(string $class): array
	{
		$root = realpath(__DIR__ . '/../Fixtures/Tags');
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
			null,
			[],
		);

		$described = [];
		foreach ($assembler->factsFor($class)->getRenderContexts() as $context) {
			$tags = array_keys($context->getRegistrations('tag'));
			sort($tags);
			$openings = [];
			foreach ($context->getOpenings() as $opening) {
				$openings[] = $opening['type'] . ':' . $opening['reason'];
			}

			sort($openings);
			$described[] = $context->getLabel() . ': ' . implode(', ', $tags)
				. ($openings === [] ? '' : '; open: ' . implode(', ', $openings));
		}

		sort($described);

		return $described;
	}

}
