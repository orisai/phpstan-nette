<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderWalk;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\CallableValuesControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\ConditionsControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\FinallyControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\FirstClassCallableControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\FirstClassCallablePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\PropertyHooksControl;
use function dirname;
use function implode;
use function realpath;
use function sort;

// The render contexts of renderers using each construct the tracing core reads: every context, its variables, the
// variables assigned after it (late) and what opens it.
final class SoundnessTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @requires PHP >= 8.1
	 */
	public function testAFirstClassCallableRunsWhereItIsInvokedOrHandedOver(): void
	{
		self::assertSame([
			"action 'edit' of " . FirstClassCallablePresenter::class . ' : item',
		], $this->described(FirstClassCallablePresenter::class));
		self::assertSame([
			FirstClassCallableControl::class . '::renderEvent() Soundness/t.latte: filled (maybe)',
			FirstClassCallableControl::class . '::renderInvoked() Soundness/t.latte: assigned',
			FirstClassCallableControl::class . '::renderLater() Soundness/t.latte: ; late: late',
		], $this->described(FirstClassCallableControl::class));
	}

	// The condition of an elseif, a later match arm or a later case runs only when no earlier one matched; the first
	// condition runs on every path.
	public function testALaterConditionRunsOnlyWhenTheEarlierOnesDidNotMatch(): void
	{
		self::assertSame([
			ConditionsControl::class . '::renderElseif() Soundness/t.latte: first, inElseif (maybe), inIf (maybe), second (maybe)',
			ConditionsControl::class . '::renderMatch() Soundness/t.latte: second (maybe)',
			ConditionsControl::class . '::renderSwitch() Soundness/t.latte: second (maybe)',
		], $this->described(ConditionsControl::class));
	}

	// A finally block runs on the return leaving the try: what it assigns is certain, what follows the try is not.
	public function testAFinallyBlockRunsOnEveryWayOut(): void
	{
		self::assertSame([
			FinallyControl::class . '::render() Soundness/t.latte: afterTry (maybe), finally',
		], $this->described(FinallyControl::class));
	}

	// A callable that is not a closure written as an argument runs where it is invoked: certainly when it can be no other
	// one, as an arm the path may skip otherwise, and a callable kept by unread code for later opens what it holds.
	public function testACallableValueRunsWhereItIsInvoked(): void
	{
		$stored = '; open: filter:stored, function:stored, tag:stored, variable:stored';
		self::assertSame([
			CallableValuesControl::class . '::renderCallUserFunc() Soundness/t.latte: filled, filledWith, mapped (maybe)',
			CallableValuesControl::class . '::renderKeptForLater() Soundness/t.latte: atShutdown (maybe)' . $stored,
			CallableValuesControl::class . '::renderLocal() Soundness/t.latte: arrow, closure, immediately, invoked',
			CallableValuesControl::class . '::renderReplaced() Soundness/t.latte: first (maybe), second (maybe)',
		], $this->described(CallableValuesControl::class));
	}

	// A hooked property runs its hook where it is written or read; reading a property with a set hook only assigns
	// nothing.

	/**
	 * @requires PHP >= 8.4
	 */
	public function testAPropertyHookRunsWhereThePropertyIsAccessed(): void
	{
		self::assertSame([
			PropertyHooksControl::class . '::renderGet() Soundness/t.latte: fromHook',
			PropertyHooksControl::class . '::renderRead() Soundness/t.latte: ',
			PropertyHooksControl::class . '::renderSet() Soundness/t.latte: counted',
		], $this->described(PropertyHooksControl::class));
	}

	/**
	 * @param class-string $class
	 * @return list<string>
	 */
	public function described(string $class): array
	{
		$root = realpath(__DIR__ . '/../Fixtures/Soundness');
		self::assertNotFalse($root);

		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		$walk = new PhpRenderWalk(
			self::createReflectionProvider(),
			new MethodSummaries($parser),
			[$root],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($root)),
			null,
			[],
		);

		$described = [];
		foreach ($walk->factsFor($class)->getRenderContexts() as $context) {
			$variables = [];
			foreach ($context->getVariables() as $name => $variable) {
				$variables[] = $name . ($variable['always'] ? '' : ' (maybe)');
			}

			$late = [];
			foreach ($context->getLateVariables() as $name) {
				$late[] = $name;
			}

			$openings = [];
			foreach ($context->getOpenings() as $opening) {
				$openings[] = $opening['type'] . ':' . $opening['reason'];
			}

			sort($variables);
			sort($late);
			sort($openings);
			$described[] = $context->getLabel() . ' ' . $context->getFile() . ': ' . implode(', ', $variables)
				. ($late === [] ? '' : '; late: ' . implode(', ', $late))
				. ($openings === [] ? '' : '; open: ' . implode(', ', $openings));
		}

		sort($described);

		return $described;
	}

}
