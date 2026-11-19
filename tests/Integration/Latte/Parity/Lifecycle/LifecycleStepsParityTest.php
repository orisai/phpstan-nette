<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle;

use Nette\Application\BadRequestException;
use Nette\Application\Responses\TextResponse;
use Nette\InvalidStateException;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle\Fixtures\LifecycleProbeControl;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle\Fixtures\LifecycleProbePresenter;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Throwable;
use function array_filter;
use function array_slice;
use function array_values;
use function strpos;

// The lifecycle steps ViewMutationParityTest and SetFileParityTest leave out: the constructor and the inject methods,
// which run before Presenter::run() sets the action and the view of the request, checkRequirements(), afterRender(),
// switch() and a control's signal.
final class LifecycleStepsParityTest extends LifecycleParityTestCase
{

	protected function tearDown(): void
	{
		LifecycleProbePresenter::$onConstruct = null;
		parent::tearDown();
	}

	public function testSetViewInTheConstructorIsOverwrittenByRun(): void
	{
		LifecycleProbePresenter::$onConstruct = static function (LifecycleProbePresenter $p): void {
			$p->setView('alt');
		};
		$presenter = $this->createPresenter();
		$response = $this->runPresenter($presenter);

		self::assertFalse($this->renderMethodDispatched($presenter, 'renderAlt'));
		self::assertSame(
			$this->templatePath('probe'),
			$this->resolvedFile($response),
			'run() sets the action and the view of the request after the constructor, so setView() there has no effect',
		);
	}

	public function testChangeActionInTheConstructorIsOverwrittenByRun(): void
	{
		LifecycleProbePresenter::$onConstruct = static function (LifecycleProbePresenter $p): void {
			$p->changeAction('switched');
		};
		$presenter = $this->createPresenter();
		$response = $this->runPresenter($presenter);

		self::assertTrue($this->renderMethodDispatched($presenter, 'actionProbe'));
		self::assertFalse($this->renderMethodDispatched($presenter, 'actionSwitched'));
		self::assertSame($this->templatePath('probe'), $this->resolvedFile($response));
	}

	// The container calls injectPrimary() of Presenter before the inject methods of its descendants.
	public function testSetViewInAnInjectMethodIsOverwrittenByRun(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['inject'] = static function (LifecycleProbePresenter $p): void {
			$p->setView('alt');
		};
		$presenter->injectProbe();
		$response = $this->runPresenter($presenter);

		self::assertFalse($this->renderMethodDispatched($presenter, 'renderAlt'));
		self::assertSame($this->templatePath('probe'), $this->resolvedFile($response));
	}

	public function testChangeActionInAnInjectMethodIsOverwrittenByRun(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['inject'] = static function (LifecycleProbePresenter $p): void {
			$p->changeAction('switched');
		};
		$presenter->injectProbe();
		$response = $this->runPresenter($presenter);

		self::assertTrue($this->renderMethodDispatched($presenter, 'actionProbe'));
		self::assertSame($this->templatePath('probe'), $this->resolvedFile($response));
	}

	public function testSetFileInTheConstructorFailsForWantOfTheTemplateFactory(): void
	{
		LifecycleProbePresenter::$onConstruct = static function (LifecycleProbePresenter $p): void {
			$p->getTemplate()->setFile(__DIR__ . '/Fixtures/templates/custom.latte');
		};

		$this->expectException(InvalidStateException::class);
		$this->createPresenter();
	}

	public function testSetFileInAnInjectMethodWins(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['inject'] = static function (LifecycleProbePresenter $p): void {
			$p->getTemplate()->setFile(__DIR__ . '/Fixtures/templates/custom.latte');
		};
		$presenter->injectProbe();
		$response = $this->runPresenter($presenter);

		self::assertSame($this->customTemplatePath(), $this->resolvedFile($response));
		self::assertFalse($this->formatTemplateFilesWasConsulted($presenter));
	}

	public function testSetViewInCheckRequirementsSelectsTheView(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['checkRequirements'] = static function (LifecycleProbePresenter $p): void {
			$p->setView('alt');
		};
		$response = $this->runPresenter($presenter);

		self::assertTrue($this->renderMethodDispatched($presenter, 'actionProbe'));
		self::assertTrue($this->renderMethodDispatched($presenter, 'renderAlt'));
		self::assertSame($this->templatePath('alt'), $this->resolvedFile($response));
	}

	public function testChangeActionInCheckRequirementsRedispatchesTheAction(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['checkRequirements'] = static function (LifecycleProbePresenter $p): void {
			$p->changeAction('switched');
		};
		$response = $this->runPresenter($presenter);

		self::assertFalse($this->renderMethodDispatched($presenter, 'actionProbe'));
		self::assertTrue($this->renderMethodDispatched($presenter, 'actionSwitched'));
		self::assertSame($this->templatePath('switched'), $this->resolvedFile($response));
	}

	// An action with no method and no template runs no method of its own and fails at the template render with a 404
	// (ruling 2026-11-19: a written action that does not exist is reported).
	public function testChangeActionToAnActionWithNoMethodAndNoTemplateFailsAtTheRender(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['startup'] = static function (LifecycleProbePresenter $p): void {
			$p->changeAction('ghost');
		};

		try {
			$this->runPresenter($presenter);
			self::fail('The request was expected to fail.');
		} catch (BadRequestException $e) {
			self::assertSame(404, $e->getHttpCode());
			self::assertStringContainsString('ghost', $e->getMessage());
		}

		self::assertFalse($this->renderMethodDispatched($presenter, 'actionProbe'));
		self::assertContains('beforeRender', $presenter->log);
		self::assertContains('formatTemplateFiles(view=ghost)', $presenter->log);
	}

	// A view needs only its template file: setView() to a view with no template fails the same way, while the action
	// method of the request has run.
	public function testSetViewToAViewWithNoTemplateFailsAtTheRender(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['action'] = static function (LifecycleProbePresenter $p): void {
			$p->setView('ghost');
		};

		try {
			$this->runPresenter($presenter);
			self::fail('The request was expected to fail.');
		} catch (BadRequestException $e) {
			self::assertSame(404, $e->getHttpCode());
			self::assertStringContainsString('ghost', $e->getMessage());
		}

		self::assertTrue($this->renderMethodDispatched($presenter, 'actionProbe'));
	}

	// An action with a method and no template needs none as long as it sends another response.
	public function testAnActionWithAMethodSendingAResponseNeedsNoTemplate(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['action'] = static function (LifecycleProbePresenter $p): void {
			$p->setView('ghost');
			$p->sendPayload();
		};

		self::assertNotInstanceOf(TextResponse::class, $this->runPresenter($presenter));
	}

	public function testSetFileInCheckRequirementsWins(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['checkRequirements'] = static function (LifecycleProbePresenter $p): void {
			$p->getTemplate()->setFile(__DIR__ . '/Fixtures/templates/custom.latte');
		};
		$response = $this->runPresenter($presenter);

		self::assertSame($this->customTemplatePath(), $this->resolvedFile($response));
	}

	public function testChangeActionInAfterRenderStillSelectsTheFile(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['afterRender'] = static function (LifecycleProbePresenter $p): void {
			$p->changeAction('switched');
		};
		$response = $this->runPresenter($presenter);

		self::assertSame($this->templatePath('switched'), $this->resolvedFile($response));
	}

	public function testSetFileInAfterRenderWins(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['afterRender'] = static function (LifecycleProbePresenter $p): void {
			$p->getTemplate()->setFile(__DIR__ . '/Fixtures/templates/custom.latte');
		};
		$response = $this->runPresenter($presenter);

		self::assertSame($this->customTemplatePath(), $this->resolvedFile($response));
		self::assertFalse($this->formatTemplateFilesWasConsulted($presenter));
	}

	public function testSwitchInTheActionRedispatchesTheActionAndTheView(): void
	{
		self::requireSwitch();
		$presenter = $this->createPresenter();
		$presenter->hooks['action'] = static function (LifecycleProbePresenter $p): void {
			$p->switch('switched');
		};
		$response = $this->runPresenter($presenter);

		self::assertTrue($this->renderMethodDispatched($presenter, 'actionSwitched'));
		self::assertTrue($this->renderMethodDispatched($presenter, 'renderSwitched'));
		self::assertFalse($this->renderMethodDispatched($presenter, 'renderProbe'));
		self::assertSame($this->templatePath('switched'), $this->resolvedFile($response));
	}

	public function testSwitchInTheRenderMethodRedispatchesTheView(): void
	{
		self::requireSwitch();
		$presenter = $this->createPresenter();
		$presenter->hooks['render'] = static function (LifecycleProbePresenter $p): void {
			$p->switch('switched');
		};
		$response = $this->runPresenter($presenter);

		self::assertFalse($this->renderMethodDispatched($presenter, 'actionSwitched'));
		self::assertTrue($this->renderMethodDispatched($presenter, 'renderSwitched'));
		self::assertSame('probe', $presenter->getAction());
		self::assertSame($this->templatePath('switched'), $this->resolvedFile($response));
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function provideStepsSwitchFailsIn(): iterable
	{
		yield 'startup' => ['startup'];

		yield 'signal' => ['signal'];

		yield 'beforeRender' => ['beforeRender'];

		yield 'afterRender' => ['afterRender'];
	}

	/**
	 * @dataProvider provideStepsSwitchFailsIn
	 */
	public function testSwitchOutsideTheActionAndTheRenderMethodFailsTheRequest(string $step): void
	{
		self::requireSwitch();
		$presenter = $this->createPresenter();
		$presenter->hooks[$step] = static function (LifecycleProbePresenter $p): void {
			$p->switch('switched');
		};

		$failed = null;
		try {
			$this->runPresenter($presenter, $step === 'signal' ? ['do' => 'probe'] : []);
		} catch (Throwable $e) {
			$failed = $e;
		}

		self::assertNotNull($failed, 'switch() outside action<Action>() and render<View>() is not caught by run()');
		self::assertFalse($this->renderMethodDispatched($presenter, 'renderSwitched'));
	}

	public function testSetFileInAControlSignalHandlerIsWhatItsRenderRenders(): void
	{
		$presenter = $this->createPresenter();
		$control = $presenter->getComponent('probeControl');
		$control->hooks['signal'] = static function (LifecycleProbeControl $c): void {
			$c->getTemplate()->setFile(__DIR__ . '/Fixtures/templates/custom.latte');
		};
		$this->runPresenter($presenter, ['do' => 'probeControl-probe']);
		$control->render();

		self::assertSame(['handleProbe', 'render'], $control->log);
		self::assertSame($this->customTemplatePath(), $control->renderedFile);
	}

	public function testASignalOfANestedControlRunsBeforeItsRender(): void
	{
		$presenter = $this->createPresenter();
		$control = $presenter->getComponent('probeControl');
		$inner = $control->getComponent('inner');
		$inner->hooks['signal'] = static function (LifecycleProbeControl $c): void {
			$c->getTemplate()->setFile(__DIR__ . '/Fixtures/templates/custom.latte');
		};
		$this->runPresenter($presenter, ['do' => 'probeControl-inner-probe']);
		$inner->render();

		self::assertSame([], $control->log);
		self::assertSame(['handleProbe', 'render'], $inner->log);
		self::assertSame($this->customTemplatePath(), $inner->renderedFile);
	}

	public function testAControlSignalChangingThePresenterViewSelectsTheFile(): void
	{
		$presenter = $this->createPresenter();
		$control = $presenter->getComponent('probeControl');
		$control->hooks['signal'] = static function (LifecycleProbeControl $c): void {
			$c->getPresenter()->setView('alt');
		};
		$response = $this->runPresenter($presenter, ['do' => 'probeControl-probe']);

		self::assertTrue($this->renderMethodDispatched($presenter, 'renderAlt'));
		self::assertSame($this->templatePath('alt'), $this->resolvedFile($response));
	}

	public function testAMethodWiredAsAFormCallbackRunsInTheSignalStepAndChangesTheView(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['formSucceeded'] = static function (LifecycleProbePresenter $p): void {
			$p->setView('alt');
		};
		$response = $this->runPresenter(
			$presenter,
			[],
			['_do' => 'probeArrayForm-submit', 'val' => 'x', 'send' => 'Save'],
		);

		self::assertSame(
			['checkRequirements(class)', 'startup', 'checkRequirements(actionProbe)', 'actionProbe', 'probeArrayFormSucceeded', 'beforeRender'],
			array_slice($presenter->log, 0, 6),
		);
		self::assertTrue($this->renderMethodDispatched($presenter, 'renderAlt'));
		self::assertSame($this->templatePath('alt'), $this->resolvedFile($response));
	}

	/**
	 * @return iterable<string, array{string, string, list<string>, list<string>, string}>
	 */
	public static function provideActionAndViewWrites(): iterable
	{
		// The step, the write, the methods that run, those that do not, the action after the request.
		yield 'changeAction() in startup() decides the action method' => [
			'startup',
			'changeAction',
			['checkRequirements(actionSwitched)', 'actionSwitched', 'checkRequirements(renderSwitched)', 'renderSwitched'],
			['actionProbe', 'renderProbe'],
			'switched',
		];

		yield 'changeAction() in the action method decides the render method only' => [
			'action',
			'changeAction',
			['actionProbe', 'checkRequirements(renderSwitched)', 'renderSwitched'],
			['actionSwitched', 'renderProbe'],
			'switched',
		];

		yield 'changeAction() in the signal decides the render method only' => [
			'signal',
			'changeAction',
			['actionProbe', 'handleProbe', 'renderSwitched'],
			['actionSwitched', 'renderProbe'],
			'switched',
		];

		yield 'changeAction() in beforeRender() decides the render method only' => [
			'beforeRender',
			'changeAction',
			['actionProbe', 'renderSwitched'],
			['actionSwitched', 'renderProbe'],
			'switched',
		];

		yield 'setView() in startup() keeps the action method' => [
			'startup',
			'setView',
			['checkRequirements(actionProbe)', 'actionProbe', 'checkRequirements(renderAlt)', 'renderAlt'],
			['renderProbe'],
			'probe',
		];

		yield 'setView() in the action method decides the render method' => [
			'action',
			'setView',
			['actionProbe', 'renderAlt'],
			['renderProbe'],
			'probe',
		];

		yield 'setView() in the signal decides the render method' => [
			'signal',
			'setView',
			['actionProbe', 'handleProbe', 'renderAlt'],
			['renderProbe'],
			'probe',
		];
	}

	/**
	 * @param list<string> $ran
	 * @param list<string> $notRan
	 *
	 * @dataProvider provideActionAndViewWrites
	 */
	public function testWhatAnActionOrAViewWrittenInAStepDecides(
		string $step,
		string $write,
		array $ran,
		array $notRan,
		string $action
	): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks[$step] = static function (LifecycleProbePresenter $p) use ($write): void {
			if ($write === 'changeAction') {
				$p->changeAction('switched');
			} else {
				$p->setView('alt');
			}
		};
		$response = $this->runPresenter($presenter, $step === 'signal' ? ['do' => 'probe'] : []);

		foreach ($ran as $method) {
			self::assertContains($method, $presenter->log, $method . ' runs');
		}

		foreach ($notRan as $method) {
			self::assertNotContains($method, $presenter->log, $method . ' does not run');
		}

		self::assertSame($action, $presenter->getAction());
		self::assertSame(
			$this->templatePath($write === 'changeAction' ? 'switched' : 'alt'),
			$this->resolvedFile($response),
		);
	}

	// checkRequirements() runs for the class and again for every method tryCall() runs: a write in its run for the
	// render method changes the file, not the render method already chosen.
	public function testCheckRequirementsRunsForEveryMethodTheRequestCalls(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['checkRequirements:renderProbe'] = static function (LifecycleProbePresenter $p): void {
			$p->setView('alt');
		};
		$response = $this->runPresenter($presenter);

		self::assertContains('renderProbe', $presenter->log);
		self::assertNotContains('renderAlt', $presenter->log);
		self::assertSame($this->templatePath('alt'), $this->resolvedFile($response));
	}

	public function testSwitchInTheActionRunsTheOtherActionMethodAfterItsRequirements(): void
	{
		self::requireSwitch();
		$presenter = $this->createPresenter();
		$presenter->hooks['action'] = static function (LifecycleProbePresenter $p): void {
			$p->switch('switched');
		};
		$this->runPresenter($presenter);

		self::assertSame(
			['checkRequirements(actionProbe)', 'actionProbe', 'checkRequirements(actionSwitched)', 'actionSwitched'],
			array_values(array_filter(
				$presenter->log,
				static fn (string $entry): bool => strpos($entry, 'action') !== false,
			)),
		);
	}

	public function testSetFileInAControlRenderMethodIsWhatItRenders(): void
	{
		$presenter = $this->createPresenter();
		$control = $presenter->getComponent('probeControl');
		$control->hooks['render'] = static function (LifecycleProbeControl $c): void {
			$c->getTemplate()->setFile(__DIR__ . '/Fixtures/templates/custom.latte');
		};
		$this->runPresenter($presenter);
		$control->render();

		self::assertSame(['render'], $control->log);
		self::assertSame($this->customTemplatePath(), $control->renderedFile);
	}

	private static function requireSwitch(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/application', '^3.2');
	}

}
