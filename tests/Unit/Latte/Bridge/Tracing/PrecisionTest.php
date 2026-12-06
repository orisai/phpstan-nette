<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use Nette\Application\UI\Component;
use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderContextSelection;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\Api\PrecisionApiHelpPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\CreateTemplateCallsControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\CreateTemplateClosureControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionAttachmentsControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionContentControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionDownloadPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionEarlySendPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionGridControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionHomepagePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionIdentityControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionNeverPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionPdfPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionStringRenderControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionTraitAliasControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\PrecisionUnrenderedMailer;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideNever;
use function array_keys;
use function dirname;
use function implode;
use function ksort;
use function realpath;
use function sort;

/**
 * Fully readable first-party code keeps its findings certain: nothing in these renderers is conditional or unread.
 */
final class PrecisionTest extends PHPStanTestCase
{

	use VersionGroupGate;

	// phpstan/phpstan-nette's list.
	private const NETTE_EARLY_TERMINATING = [
		Component::class => ['error'],
		Presenter::class => [
			'redirect',
			'redirectUrl',
			'sendJson',
			'sendPayload',
			'sendResponse',
			'sendTemplate',
			'terminate',
			'forward',
		],
	];

	/**
	 * @return iterable<string, array{class-string, string, list<string>, array<string, string>, array<string, string>}>
	 */
	public static function provideRenders(): iterable
	{
		$stored = ['filter:stored', 'function:stored', 'tag:stored', 'variable:stored'];
		$handler = 'in a handler of ' . PrecisionGridControl::class . '::reload(), which the event may not run';

		yield 'closures passed while createTemplate() registers' => [
			CreateTemplateClosureControl::class,
			CreateTemplateClosureControl::class . '::render()',
			[],
			['countMark' => 'always'],
			['czDate' => 'always', 'number' => 'always', 'smile' => 'always'],
		];

		yield 'calls between the assignments of createTemplate()' => [
			CreateTemplateCallsControl::class,
			CreateTemplateCallsControl::class . '::render()',
			[],
			[
				'files' => 'always',
				'formId' => 'always',
				'projectEntity' => 'always',
				'projectId' => 'always',
				'upload' => 'always',
			],
			[],
		];

		yield 'a template factory that may throw, reflection and internal functions on the renderer' => [
			PrecisionAttachmentsControl::class,
			PrecisionContentControl::class . '::render()',
			[],
			[
				'files' => 'always',
				'formId' => 'always',
				'projectEntity' => 'always',
				'projectId' => 'always',
				'thumbnailUrl' => 'always',
			],
			[],
		];

		// The implementation of the hook is a subclass's, which the trace of the abstract class does not read.
		yield 'an abstract hook of an abstract renderer' => [
			PrecisionContentControl::class,
			PrecisionContentControl::class . '::renderSourced()',
			[
				'filter:renderer in unread call',
				'function:renderer in unread call',
				'tag:renderer in unread call',
				'variable:renderer in unread call',
			],
			['sourced' => 'always'],
			[],
		];

		yield 'an event runs the handlers the class appends' => [
			PrecisionGridControl::class,
			PrecisionGridControl::class . '::render()',
			[],
			['afterEvent' => 'always', 'fromHandler' => 'maybe:' . $handler, 'late' => 'maybe:' . $handler],
			[],
		];

		yield 'an event of another object is handed its arguments only' => [
			PrecisionGridControl::class,
			PrecisionGridControl::class . '::renderForeign()',
			[],
			[],
			[],
		];

		yield 'a static call on a typed expression is followed' => [
			PrecisionGridControl::class,
			PrecisionGridControl::class . '::renderStatic()',
			[],
			[],
			[],
		];

		yield 'a nullable parameter bound to the renderer dispatches on it, and a link keeps it without opening' => [
			PrecisionPresenter::class,
			"action 'default' of " . PrecisionPresenter::class,
			[],
			['shown' => 'always'],
			[],
		];

		yield 'an object a readable constructor keeps the renderer in, dropped at once, keeps it closed' => [
			PrecisionPresenter::class,
			"action 'keep' of " . PrecisionPresenter::class,
			[],
			['shown' => 'always'],
			[],
		];

		yield 'an object keeping the renderer stored where nothing follows it opens it as the renderer' => [
			PrecisionPresenter::class,
			"action 'kept' of " . PrecisionPresenter::class,
			['filter:renderer stored', 'function:renderer stored', 'tag:renderer stored', 'variable:renderer stored'],
			['shown' => 'always'],
			[],
		];

		yield 'a stored closure capturing the template opens it' => [
			PrecisionGridControl::class,
			PrecisionGridControl::class . '::renderStoredCapture()',
			$stored,
			[],
			[],
		];
	}

	/**
	 * @param class-string $class
	 * @param list<string> $openings
	 * @param array<string, string> $variables
	 * @param array<string, string> $filters
	 *
	 * @dataProvider provideRenders
	 */
	public function testReadableCodeStaysCertain(
		string $class,
		string $label,
		array $openings,
		array $variables,
		array $filters
	): void
	{
		$found = null;
		foreach ($this->walk()->factsFor($class)->getRenderContexts() as $context) {
			if ($context->getLabel() === $label) {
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
			$actualVariables[$name] = $variable['always'] ? 'always' : 'maybe:' . $variable['reason'];
		}

		ksort($actualVariables);
		$actualFilters = [];
		foreach ($found->getRegistrations('filter') as $name => $registration) {
			$actualFilters[$name] = $registration['always'] ? 'always' : 'maybe:' . $registration['reason'];
		}

		ksort($actualFilters);
		self::assertSame($openings, $actualOpenings);
		self::assertSame($variables, $actualVariables);
		self::assertSame($filters, $actualFilters);
	}

	// A renderer whose render the trace does not see: what each way into it does on every path returning from it is
	// certain, a guard throwing before it included.
	public function testRegistrationsOfARendererWithoutASeenRenderStayCertain(): void
	{
		$facts = $this->walk()->factsFor(PrecisionUnrenderedMailer::class);
		self::assertSame([], $facts->getRenderContexts());

		$variables = [];
		foreach ($facts->getAssignments() as $name => $assignment) {
			$variables[$name] = $assignment->getTypeString() . ' ' . $assignment->getCertainty();
		}

		$filters = [];
		foreach ($facts->getFilters() as $name => $filter) {
			$filters[$name] = $filter->getCertainty();
		}

		self::assertSame(
			['reminder' => 'true happens', 'sender' => "'office' happens", 'subject' => 'string happens'],
			$variables,
		);
		self::assertSame(['trimmed' => 'happens', 'upper' => 'happens'], $filters);
		self::assertSame([], $facts->getOpenFilterSites());
	}

	// A presenter building a template per action and handing it on: what each action assigns on its template is certain
	// for that template's file, a guard redirecting or throwing before the template exists takes nothing from it, and
	// a text response, a string cast and a response whose send() the trace reads rendering it are renders.
	public function testTemplatesAPresenterBuildsPerActionKeepTheirOwnAssignments(): void
	{
		$facts = $this->walk()->factsFor(PrecisionPdfPresenter::class);
		$described = [];
		foreach (['render' => $facts->getRenderContexts(), 'end' => $facts->getEndContexts()] as $kind => $contexts) {
			foreach ($contexts as $context) {
				$variables = [];
				foreach ($context->getVariables() as $name => $variable) {
					$variables[] = $name . ($variable['always'] ? '' : ' (maybe)');
				}

				sort($variables);
				$described[] = $kind . ' ' . $context->getFile() . ': ' . implode(', ', $variables);
			}
		}

		self::assertSame([
			'render App/Precision/templates/help.latte: download, extra (maybe), logo',
			'render App/Precision/templates/mail.latte: greeting, logo',
			'render App/Precision/templates/preview.latte: logo, title',
			'render App/Precision/templates/instruction.latte: logo, project',
		], $described);
	}

	// Every path of a presenter redirects before its render: it renders no view and no layout, and is no renderer of
	// the templates its discovery links to it; one that renders a template is.
	public function testAPresenterWhosePathsAllRedirectRendersItsTemplatesOnlyElsewhere(): void
	{
		$facts = $this->walk()->factsFor(PrecisionHomepagePresenter::class);

		self::assertSame([], $facts->getRenderContexts());
		self::assertTrue($facts->isLifecycleTraced());
		self::assertTrue(RenderContextSelection::isUnrendered(
			$facts,
			CandidatePath::KIND_FORMULA,
			'default',
			'App/Precision/templates/Homepage/default.latte',
		));
		self::assertTrue(RenderContextSelection::isUnrendered(
			$facts,
			CandidatePath::KIND_LAYOUT,
			null,
			'App/Precision/templates/@layout.latte',
		));
		self::assertTrue(RenderContextSelection::rendersNoView(
			$facts,
			CandidatePath::KIND_LAYOUT,
			null,
			'App/Precision/templates/@layout.latte',
		));
		self::assertFalse(RenderContextSelection::rendersNoView(
			$this->walk()->factsFor(PrecisionPdfPresenter::class),
			CandidatePath::KIND_LAYOUT,
			null,
			'App/Precision/templates/@layout.latte',
		));
	}

	// A template a presenter creates carries what its createTemplate() chain registers: the override, the trait method
	// it calls under an alias, and the parent factory that one calls.
	public function testATemplateFromAnAliasedCreateTemplateChainCarriesItsRegistrations(): void
	{
		self::assertSame([
			'render App/Precision/templates/help-detail.latte: formatDescription; download, logo, news',
			'render App/Precision/templates/detail.latte: formatDescription; logo, news',
		], $this->described(PrecisionDownloadPresenter::class));
	}

	// A template converted to a string renders, wherever the expression stands.
	public function testAStringConversionAnywhereIsARender(): void
	{
		$files = [];
		foreach ($this->walk()->factsFor(PrecisionStringRenderControl::class)->getRenderContexts() as $context) {
			$files[] = $context->getFile() . ': ' . ($context->getVariables()['position']['always'] ?? false ? 'always' : '?');
		}

		sort($files);
		self::assertSame([
			'App/Precision/templates/positions/argument.latte: always',
			'App/Precision/templates/positions/concatenated.latte: always',
			'App/Precision/templates/positions/condition.latte: always',
			'App/Precision/templates/positions/echoed.latte: always',
			'App/Precision/templates/positions/interpolated.latte: always',
			'App/Precision/templates/positions/item.latte: always',
			'App/Precision/templates/positions/property.latte: always',
			'App/Precision/templates/positions/returned.latte: always',
		], $files);
	}

	// Paths joining where the code decides nothing, a send ending the action early and the action's end entering
	// shutdown(), still give why one lacks a variable.
	public function testPathsJoiningOutsideABranchNameTheirReason(): void
	{
		$reasons = [];
		foreach ($this->walk()->factsFor(PrecisionEarlySendPresenter::class)->getRenderContexts() as $context) {
			foreach ($context->getVariables() as $name => $variable) {
				$reasons[$name] = $variable['reason'];
			}
		}

		self::assertSame(['early' => 'conditionally', 'late' => 'conditionally'], $reasons);
	}

	// A value is followed through locals: an alias of a template or of the renderer is the same object, a template a
	// helper returns is the one it built, a parameter is what the caller passes, and a value a loop leaves in a local
	// for its next run reaches it there. Objects created with the renderer keep it in their fields, a cycle of them
	// included, and a call on one runs on it. A template stored where nothing follows it - a static property, the
	// renderer's own property, an object whose code is not read - stays open.
	public function testIdentityFollowsValuesThroughLocals(): void
	{
		self::assertSame([
			'render ' . PrecisionIdentityControl::class . '::renderAlias() App/Precision/identity/alias.latte: aliased; aliased',
			'render ' . PrecisionIdentityControl::class . '::renderByReference() App/Precision/identity/reference.latte: '
				. '; ; filter:unread call, function:unread call, tag:unread call, variable:unread call',
			'render ' . PrecisionIdentityControl::class . '::renderCarried() App/Precision/identity/carried.latte: '
				. '; carried (maybe)',
			'render ' . PrecisionIdentityControl::class . '::renderGrid() App/Precision/identity/grid.latte: ; column',
			'render ' . PrecisionIdentityControl::class . '::renderGridKept() App/Precision/identity/kept.latte: ; ; '
				. 'filter:renderer stored, function:renderer stored, tag:renderer stored, variable:renderer stored',
			'render ' . PrecisionIdentityControl::class . '::renderRecursive() App/Precision/identity/recursive.latte: '
				. '; depth',
			'render ' . PrecisionIdentityControl::class . '::renderRendererAlias() App/Precision/identity/renderer.latte: '
				. '; throughRenderer',
			'render ' . PrecisionIdentityControl::class . '::renderReturned() App/Precision/identity/returned.latte: '
				. '; afterReturn, built',
			'render ' . PrecisionIdentityControl::class . '::renderReturnedOwn() App/Precision/identity/own.latte: '
				. '; fromHelper',
			'render ' . PrecisionIdentityControl::class . '::renderStatic() App/Precision/identity/static.latte: '
				. '; ; filter:stored, function:stored, tag:stored, variable:stored',
			'render ' . PrecisionIdentityControl::class . '::renderUnreadableHolder() '
				. 'App/Precision/identity/unreadable.latte: ; ; '
				. 'filter:unread call, function:unread call, tag:unread call, variable:unread call',
		], $this->labelled(PrecisionIdentityControl::class));
	}

	// A method that never returns ends the path only after its body ran: what it assigns before sending the template is
	// rendered, one only throwing renders nothing, an override of a terminating method does its work first, a vendor
	// method rendering the template before it exits renders it - one earlyTerminatingMethodCalls names too -, and a
	// conditional call leaves the other arm alive.
	public function testNeverReturningMethodsRunBeforeTheyEndThePath(): void
	{
		self::assertSame([
			"render action 'failed' of " . PrecisionNeverPresenter::class . ' : ; afterFail',
			"render action 'noted' of " . PrecisionNeverPresenter::class . ' App/Precision/never/noted.latte: noted; noted',
			"render action 'override' of " . PrecisionNeverPresenter::class . ' App/Precision/never/override.latte: '
				. '; beforeSend, inOverride',
			"render action 'stopped' of " . PrecisionNeverPresenter::class . ' App/Precision/never/stopped.latte: '
				. '; stopped',
			"render action 'vendor' of " . PrecisionNeverPresenter::class . ' App/Precision/never/vendor.latte: '
				. '; beforeVendor, finished',
		], $this->labelled(
			PrecisionNeverPresenter::class,
			self::NETTE_EARLY_TERMINATING + [OutsideNever::class => ['stop']],
		));
	}

	// A trait method called under any alias is followed: renamed with a visibility change, chosen with insteadof and
	// the other one aliased, aliased in a trait another trait uses, and a static one.
	public function testTraitMethodsCalledUnderAnAliasAreFollowed(): void
	{
		self::assertSame([
			'render ' . PrecisionTraitAliasControl::class . '::render() App/Precision/aliases.latte: '
				. '; deep, other, plain, stamped',
		], $this->labelled(PrecisionTraitAliasControl::class));
	}

	/**
	 * @param class-string $class
	 * @param array<string, list<string>> $earlyTerminatingMethodCalls
	 * @return list<string>
	 */
	private function labelled(string $class, array $earlyTerminatingMethodCalls = []): array
	{
		$described = [];
		foreach ($this->walk($earlyTerminatingMethodCalls)->factsFor($class)->getRenderContexts() as $context) {
			$variables = [];
			foreach ($context->getVariables() as $name => $variable) {
				$variables[] = $name . ($variable['always'] ? '' : ' (maybe)');
			}

			$filters = [];
			foreach ($context->getRegistrations('filter') as $name => $registration) {
				$filters[] = $name . ($registration['always'] ? '' : ' (maybe)');
			}

			$openings = [];
			foreach ($context->getOpenings() as $opening) {
				$openings[] = $opening['type'] . ':' . $opening['reason'];
			}

			sort($variables);
			sort($filters);
			sort($openings);
			$described[] = 'render ' . $context->getLabel() . ' ' . $context->getFile() . ': ' . implode(', ', $filters)
				. '; ' . implode(', ', $variables) . ($openings === [] ? '' : '; ' . implode(', ', $openings));
		}

		sort($described);

		return $described;
	}

	/**
	 * @param class-string $class
	 * @return list<string>
	 */
	private function described(string $class): array
	{
		$facts = $this->walk()->factsFor($class);
		$described = [];
		foreach (['render' => $facts->getRenderContexts(), 'end' => $facts->getEndContexts()] as $kind => $contexts) {
			foreach ($contexts as $context) {
				$variables = [];
				foreach ($context->getVariables() as $name => $variable) {
					$variables[] = $name . ($variable['always'] ? '' : ' (maybe)');
				}

				$filters = [];
				foreach ($context->getRegistrations('filter') as $name => $registration) {
					$filters[] = $name . ($registration['always'] ? '' : ' (maybe)');
				}

				sort($variables);
				sort($filters);
				$described[] = $kind . ' ' . $context->getFile() . ': ' . implode(', ', $filters) . '; '
					. implode(', ', $variables);
			}
		}

		return $described;
	}

	// The terminating calls of an API presenter end only the arms that make them: a catch arm calling a `@return never`
	// method, a guard sending an error, a sendResponse() override PHPStan's earlyTerminatingMethodCalls name. The action
	// still renders its template as a string, with what its trait's createTemplate() registers.
	public function testTerminatingCallsEndOnlyTheArmsMakingThem(): void
	{
		$facts = $this->walk(self::NETTE_EARLY_TERMINATING)->factsFor(PrecisionApiHelpPresenter::class);
		$described = [];
		foreach ($facts->getRenderContexts() as $context) {
			$described[] = $context->getLabel() . ' -> ' . $context->getFile() . ': '
				. implode(', ', array_keys($context->getRegistrations('filter'))) . '; '
				. implode(', ', array_keys($context->getVariables()))
				. ($context->getVariables()['news']['always'] ?? false ? '' : ' (news maybe)');
		}

		self::assertSame(
			["action 'readDetail' of " . PrecisionApiHelpPresenter::class
				. ' -> App/Precision/Api/templates/api-detail.latte: formatDescription; news'],
			$described,
		);
	}

	/**
	 * @param array<string, list<string>> $earlyTerminatingMethodCalls
	 */
	private function walk(array $earlyTerminatingMethodCalls = []): RenderFactsAssembler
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
			null,
			$earlyTerminatingMethodCalls,
		);
	}

}
