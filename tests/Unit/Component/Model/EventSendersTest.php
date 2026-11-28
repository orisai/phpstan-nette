<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Model;

use Nette\Application\Application;
use Nette\Application\UI\Component;
use Nette\Application\UI\Form as UiForm;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\TemplateFactory;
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
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Component\Model\Fixtures\EventSendersProbe;
use function assert;

// The positions of the object an event passes to its handlers, read from the installed vendor code: what the
// inventory in docs/internals/component.md lists for every `on*` event of the supported Nette packages.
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
		yield 'button onClick' => [SubmitButton::class, 'onClick', [0]];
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

	// The dispatch by parameter types the table states, as nette/forms runs it.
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

	private function senders(): EventSenders
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);

		return new EventSenders(self::getContainer()->getByType(ReflectionProvider::class), $parser);
	}

}
