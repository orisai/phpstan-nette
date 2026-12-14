<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Opaque\OpaqueHandOverControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideContract;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideFiller;
use function dirname;
use function ksort;
use function realpath;
use function sort;

final class OpaqueCallTracingTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @return iterable<string, array{string, list<string>, array<string, string>, array<string, string>}>
	 */
	public static function provideRenders(): iterable
	{
		$unread = ['filter:unread call', 'function:unread call', 'tag:unread call', 'variable:unread call'];
		$stored = ['filter:stored', 'function:stored', 'tag:stored', 'variable:stored'];

		yield 'nothing unread keeps the set closed' => ['renderPlain', [], ['plain' => 'always'], []];
		yield 'an interface without a known implementation' => ['renderInterface', $unread, [], []];
		yield 'a receiver the trace cannot type' => ['renderUntyped', $unread, [], []];
		yield 'the engine of the template' => ['renderUntypedEngine', $unread, [], []];
		yield 'a dynamic method name' => ['renderDynamic', $unread, [], []];
		yield 'a callable value' => ['renderCallable', $unread, [], []];
		yield 'the template nested in an array' => ['renderNested', $unread, [], []];
		yield 'the renderer holding the template' => [
			'renderRenderer',
			['filter:renderer in unread call', 'function:renderer in unread call', 'tag:renderer in unread call', 'variable:renderer in unread call'],
			[],
			[],
		];

		yield 'a callable naming a method of the renderer runs as an arm' => [
			'renderCallableArray',
			[],
			['plain' => 'maybe'],
			[],
		];

		yield 'a template stored in a property' => ['renderStored', $stored, [], []];
		yield 'a closure capturing it by reference' => ['renderCapturedByReference', $unread, [], []];
		yield 'a closure capturing it by value runs as an arm' => ['renderClosure', [], ['fromClosure' => 'maybe'], []];
		yield 'an internal function that cannot change it' => ['renderNative', [], [], []];
		yield 'call_user_func() runs the callable it is given' => ['renderNativeCallback', [], ['filled' => 'always'], []];
		yield 'a method of an internal class' => ['renderInternalClass', $unread, [], []];
		yield 'first-party bodies of other objects are entered' => [
			'renderFirstPartyHelper',
			[],
			['decorated' => 'always', 'filled' => 'always'],
			['decorated' => 'always'],
		];

		yield 'vendor bodies a traced value flows into are followed' => [
			'renderFollowedVendor',
			[],
			['constructed' => 'maybe', 'touched' => 'always', 'vendorFilled' => 'always'],
			['vendorFilter' => 'always'],
		];

		yield 'past the vendor depth the call is opaque' => ['renderTooDeep', $unread, [], []];
		yield 'modelled Nette methods are not followed' => ['renderModelled', [], [], []];
	}

	/**
	 * @param list<string> $openings
	 * @param array<string, string> $variables
	 * @param array<string, string> $filters
	 *
	 * @dataProvider provideRenders
	 */
	public function testAValueHandedToCodeTheTraceDoesNotReadOpens(
		string $render,
		array $openings,
		array $variables,
		array $filters
	): void
	{
		$found = null;
		foreach ($this->walk()->factsFor(OpaqueHandOverControl::class)->getRenderContexts() as $context) {
			if ($found === null && $context->getLabel() === OpaqueHandOverControl::class . '::' . $render . '()') {
				$found = $context;
			}
		}

		self::assertNotNull($found);
		$actualOpenings = [];
		foreach ($found->getOpenings() as $opening) {
			$actualOpenings[] = $opening['type'] . ':' . $opening['reason'];
		}

		sort($actualOpenings);
		$actualVariables = [];
		foreach ($found->getVariables() as $name => $variable) {
			$actualVariables[$name] = $variable['always'] ? 'always' : 'maybe';
		}

		ksort($actualVariables);
		$actualFilters = [];
		foreach ($found->getRegistrations('filter') as $name => $registration) {
			$actualFilters[$name] = $registration['always'] ? 'always' : 'maybe';
		}

		self::assertSame($openings, $actualOpenings);
		self::assertSame($variables, $actualVariables);
		self::assertSame($filters, $actualFilters);
	}

	/**
	 * A local passed by reference to a body the trace reads holds what the body leaves in it: null here, so nothing
	 * renders.
	 */
	public function testALocalPassedByReferenceHoldsWhatTheCalleeLeavesInIt(): void
	{
		$labels = [];
		foreach ($this->walk()->factsFor(OpaqueHandOverControl::class)->getRenderContexts() as $context) {
			$labels[$context->getLabel()] = true;
		}

		self::assertArrayNotHasKey(OpaqueHandOverControl::class . '::renderByReference()', $labels);
		self::assertArrayHasKey(OpaqueHandOverControl::class . '::renderPlain()', $labels);
	}

	public function testAFollowedVendorBodyIsAnInputOfTheFacts(): void
	{
		$readSet = $this->walk()->factsFor(OpaqueHandOverControl::class)->getReadSet();

		self::assertContains((string) (new ReflectionClass(OutsideFiller::class))->getFileName(), $readSet);
		self::assertNotContains((string) (new ReflectionClass(OutsideContract::class))->getFileName(), $readSet);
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
