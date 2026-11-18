<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle;

use Nette\InvalidStateException;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle\Fixtures\LifecycleProbeControl;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle\Fixtures\LifecycleProbePresenter;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Throwable;
use function array_slice;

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
