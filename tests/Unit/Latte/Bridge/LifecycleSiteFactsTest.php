<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\MutationFact;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Lifecycle\LifecycleConstructorTemplatePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Lifecycle\LifecycleDynamicTwoPhaseViewPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Lifecycle\LifecycleLateSameViewPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Lifecycle\LifecycleOtherRenderFirstControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Lifecycle\LifecyclePresenterViewControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Lifecycle\LifecycleResponsesPresenter;
use function array_keys;
use function array_map;
use function basename;
use function dirname;
use function realpath;

final class LifecycleSiteFactsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAViewAHelperOfTwoStepsSetsDynamicallyLeavesTheViewSetOpen(): void
	{
		$facts = $this->walk()->factsFor(LifecycleDynamicTwoPhaseViewPresenter::class);

		self::assertSame([
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_BEFORE_RENDER, MutationFact::EFFECTIVE_MAYBE, 23, null],
		], self::mutationTuples($facts->getMutations()));
		self::assertSame(['default'], array_keys($facts->getViews()));
		self::assertTrue($facts->hasOpenViewSet());
	}

	public function testAViewSetOnlyTooLateOnOnePathIsSentByTheAction(): void
	{
		$facts = $this->walk()->factsFor(LifecycleLateSameViewPresenter::class);

		self::assertSame([
			[MutationFact::KIND_SET_VIEW, MutationFact::PHASE_ACTION, MutationFact::EFFECTIVE_MAYBE, 27, 'contested'],
		], self::mutationTuples($facts->getMutations()));
		self::assertSame(['contested', 'other'], array_keys($facts->getViews()));
		self::assertSame(Certainty::HAPPENS, $facts->getViews()['contested']->getCertainty());
		self::assertFalse($facts->hasOpenViewSet());
	}

	public function testAControlSettingThePresentersViewHasNoViewMutation(): void
	{
		$facts = $this->walk()->factsFor(LifecyclePresenterViewControl::class);

		self::assertSame([], $facts->getMutations());
		self::assertSame([], $facts->getViews());
		self::assertFalse($facts->hasOpenViewSet());
	}

	public function testAFileSetBeforeAnotherTemplateRendersIsTheOneTheOwnRenderRenders(): void
	{
		$facts = $this->walk()->factsFor(LifecycleOtherRenderFirstControl::class);

		$targets = [];
		foreach ($facts->getSetFileTargets() as $target) {
			$targets[] = [basename((string) $target->getPath()), $target->getCertainty(), $target->getEffectiveness()];
		}

		self::assertSame([
			['lifecycle.latte', Certainty::HAPPENS, MutationFact::EFFECTIVE_YES],
			['other.latte', Certainty::HAPPENS, MutationFact::EFFECTIVE_YES],
		], $targets);
	}

	public function testAFileSetOnAPathIsCertainWhateverResponseAnotherPathEndsWithAtTheSameCall(): void
	{
		$facts = $this->walk()->factsFor(LifecycleResponsesPresenter::class);

		$targets = [];
		foreach ($facts->getSetFileTargets() as $target) {
			$targets[$target->getSite()['line']] = $target->getCertainty();
		}

		self::assertSame([
			14 => Certainty::HAPPENS,
			16 => Certainty::HAPPENS,
			25 => Certainty::HAPPENS,
			34 => Certainty::HAPPENS,
			36 => Certainty::HAPPENS,
			45 => Certainty::HAPPENS,
			57 => Certainty::HAPPENS,
		], $targets);

		$unsent = [];
		foreach ($facts->getUnsentSetups() as $setup) {
			$unsent[$setup['line']] = $setup['certainty'];
		}

		self::assertSame([
			14 => Certainty::HAPPENS,
			16 => Certainty::HAPPENS,
			25 => Certainty::HAPPENS,
			34 => Certainty::MAYBE,
			36 => Certainty::MAYBE,
			45 => Certainty::MAYBE,
		], $unsent);
	}

	/**
	 * Such a constructor fails for want of the template factory, so its paths only make the answers less certain.
	 */
	public function testATemplateTouchedInAPresentersConstructorTakesNothingFromWhatTheRenderAssigns(): void
	{
		$facts = $this->walk()->factsFor(LifecycleConstructorTemplatePresenter::class);

		$renders = [];
		foreach ($facts->getRenderContexts() as $context) {
			$renders[] = [
				basename((string) $context->getFile()),
				array_map(static fn (array $variable): bool => $variable['always'], $context->getVariables()),
			];
		}

		self::assertSame([['lifecycle.latte', ['early' => false, 'late' => true]]], $renders);
		self::assertSame([], $facts->getUnsentSetups());
	}

	/**
	 * @param list<MutationFact> $mutations
	 * @return list<array{string, string, string, int, string|null}>
	 */
	private static function mutationTuples(array $mutations): array
	{
		return array_map(
			static fn (MutationFact $mutation): array => [
				$mutation->getKind(),
				$mutation->getPhase(),
				$mutation->getEffectiveness(),
				$mutation->getLine(),
				$mutation->getArgument(),
			],
			$mutations,
		);
	}

	private function walk(): RenderFactsAssembler
	{
		$root = realpath(__DIR__ . '/Fixtures/Lifecycle');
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
