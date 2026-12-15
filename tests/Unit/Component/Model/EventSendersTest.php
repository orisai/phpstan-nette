<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Model;

use Nette\Application\Application;
use Nette\Application\UI\Component;
use Nette\Application\UI\Form as UiForm;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\TemplateFactory;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Container;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Form;
use Nette\Http\Session;
use Nette\Security\User;
use OriPhpstan\Nette\Component\Model\EventSenders;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;
use ReflectionFunction;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Component\Model\Fixtures\EventSendersProbe;
use function assert;
use function func_get_args;

/**
 * The positions of the object an event passes to its handlers, read from the installed vendor code for every `on*`
 * event of the supported Nette packages.
 */
final class EventSendersTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @return iterable<string, array{class-string, string, list<int>}>
	 */
	public static function provideEvents(): iterable
	{
		$resolving = (new ReflectionClass(Container::class))->hasMethod('resolveHandlerArguments');
		$session = (new ReflectionClass(Session::class))->hasProperty('onStart') ? [0] : [];

		yield 'form onSuccess' => [Form::class, 'onSuccess', $resolving ? [0, 1] : [0]];
		yield 'form onError' => [Form::class, 'onError', [0]];
		yield 'form onSubmit' => [Form::class, 'onSubmit', [0]];
		yield 'form onRender' => [Form::class, 'onRender', [0]];
		yield 'container onValidate' => [Container::class, 'onValidate', $resolving ? [0, 1] : [0]];
		yield 'form onValidate' => [Form::class, 'onValidate', $resolving ? [0, 1] : [0]];
		yield 'button onClick' => [SubmitButton::class, 'onClick', $resolving ? [0, 1] : [0]];
		yield 'button onInvalidClick' => [SubmitButton::class, 'onInvalidClick', [0]];
		yield 'application form onAnchor' => [UiForm::class, 'onAnchor', [0]];
		yield 'component onAnchor' => [Component::class, 'onAnchor', [0]];
		yield 'presenter onStartup' => [Presenter::class, 'onStartup', [0]];
		yield 'presenter onRender' => [Presenter::class, 'onRender', [0]];
		yield 'presenter onShutdown' => [Presenter::class, 'onShutdown', [0]];
		yield 'presenter onAnchor' => [Presenter::class, 'onAnchor', [0]];
		yield 'application onStartup' => [Application::class, 'onStartup', [0]];
		yield 'application onShutdown' => [Application::class, 'onShutdown', [0]];
		yield 'application onRequest' => [Application::class, 'onRequest', [0]];
		yield 'application onPresenter' => [Application::class, 'onPresenter', [0]];
		yield 'application onResponse' => [Application::class, 'onResponse', [0]];
		yield 'application onError' => [Application::class, 'onError', [0]];
		yield 'user onLoggedIn' => [User::class, 'onLoggedIn', [0]];
		yield 'user onLoggedOut' => [User::class, 'onLoggedOut', [0]];
		yield 'session onStart' => [Session::class, 'onStart', $session];
		yield 'session onBeforeWrite' => [Session::class, 'onBeforeWrite', $session];
		yield 'template factory onCreate gives the template' => [TemplateFactory::class, 'onCreate', []];
		yield 'no such event' => [Form::class, 'onNothing', []];
		yield 'fired with $this' => [EventSendersProbe::class, 'onFirst', [0]];
		yield 'fired with $this second' => [EventSendersProbe::class, 'onSecond', [1]];
		yield 'fired by sites that differ' => [EventSendersProbe::class, 'onDiffering', []];
		yield 'iterated' => [EventSendersProbe::class, 'onIterated', []];
		yield 'fired in a trait' => [EventSendersProbe::class, 'onTraited', [0]];
		yield 'never fired' => [EventSendersProbe::class, 'onNever', []];
		yield 'static' => [EventSendersProbe::class, 'onStatic', []];
		yield 'protected' => [EventSendersProbe::class, 'onProtected', []];
		yield 'fired with a spread' => [EventSendersProbe::class, 'onSpread', []];
		yield 'of an unknown class' => ['Tests\\Nowhere\\Unknown', 'onFirst', []];
	}

	/**
	 * @param class-string $class
	 * @param list<int> $expected
	 *
	 * @dataProvider provideEvents
	 */
	public function testThePositionsOfTheObject(string $class, string $event, array $expected): void
	{
		self::assertSame($expected, $this->senders()->positions($class, $event));
	}

	public function testNetteFormsGivesTheFormToTheParameterTypedAsIt(): void
	{
		$form = new Form();
		$seen = [];
		$form->onSuccess[] = static function (Form $sender) use (&$seen): void {
			$seen[] = $sender;
		};
		$invoke = new ReflectionMethod(Form::class, 'invokeHandlers');
		$invoke->setAccessible(true);
		$invoke->invoke($form, $form->onSuccess);
		self::assertSame([$form], $seen);

		if (!(new ReflectionClass(Container::class))->hasMethod('resolveHandlerArguments')) {
			return;
		}

		$second = [];
		$handlers = [static function (array $values, Form $sender) use (&$second): void {
			$second[] = $sender;
		}];
		$invoke->invoke($form, $handlers);
		self::assertSame([$form], $second);
	}

	/**
	 * What Form::invokeHandlers() hands a button's onClick handler is what the senders decide: the form first to a
	 * parameter it is an instance of, then the button, then the values.
	 */
	public function testNetteFormsGivesAClickHandlerTheFormBeforeTheButton(): void
	{
		$form = new Form();
		$button = $form->addSubmit('send');
		$received = [];
		$handlers = [
			'form' => static function (Form $form) use (&$received): void {
				$received['form'] = func_get_args();
			},
			'component' => static function (IComponent $component) use (&$received): void {
				$received['component'] = func_get_args();
			},
			'untyped' => static function ($button) use (&$received): void {
				$received['untyped'] = func_get_args();
			},
			'button' => static function (SubmitButton $button) use (&$received): void {
				$received['button'] = func_get_args();
			},
			'values' => static function (array $values) use (&$received): void {
				$received['values'] = func_get_args();
			},
			'button and form' => static function (SubmitButton $button, Form $form) use (&$received): void {
				$received['button and form'] = func_get_args();
			},
			'button twice' => static function (SubmitButton $button, SubmitButton $again) use (&$received): void {
				$received['button twice'] = func_get_args();
			},
			'untyped twice' => static function ($button, $values) use (&$received): void {
				$received['untyped twice'] = func_get_args();
			},
		];
		$invoke = new ReflectionMethod(Form::class, 'invokeHandlers');
		$invoke->setAccessible(true);
		$invoke->invoke($form, $handlers, $button);

		$senders = $this->senders();
		foreach ($handlers as $name => $handler) {
			$given = ['button' => [], 'form' => []];
			foreach ($received[$name] as $position => $argument) {
				if ($argument === $button) {
					$given['button'][] = $position;
				} elseif ($argument === $form) {
					$given['form'][] = $position;
				}
			}

			$types = EventSenders::parameterTypes(new ReflectionFunction($handler));
			self::assertSame(
				$given,
				[
					'button' => $senders->positionsFor(SubmitButton::class, 'onClick', $types),
					'form' => $senders->formPositionsFor(SubmitButton::class, 'onClick', $types),
				],
				$name,
			);
		}
	}

	public function testOnlyAClickGivesTheForm(): void
	{
		$senders = $this->senders();

		self::assertTrue($senders->givesForm(SubmitButton::class, 'onClick'));
		self::assertFalse($senders->givesForm(SubmitButton::class, 'onInvalidClick'));
		self::assertFalse($senders->givesForm(Form::class, 'onSuccess'));
		self::assertSame([], $senders->formPositionsFor(Form::class, 'onSuccess', [Form::class]));
	}

	public function testAnEventDispatchedByTypeGivesAHandlerOfUnknownParametersNothing(): void
	{
		self::assertSame([], $this->senders()->positionsFor(Form::class, 'onSuccess', null));
	}

	public function testAnUnknownClassOrTypeIsNoForm(): void
	{
		$senders = $this->senders();

		self::assertFalse($senders->dispatchesByType('Tests\\Nowhere\\Unknown', 'onClick'));
		self::assertFalse($senders->givesForm('Tests\\Nowhere\\Unknown', 'onClick'));
		self::assertSame([], $senders->formPositionsFor(SubmitButton::class, 'onClick', ['Tests\\Nowhere\\Unknown']));
	}

	private function senders(): EventSenders
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);

		return new EventSenders(self::getContainer()->getByType(ReflectionProvider::class), $parser);
	}

}
