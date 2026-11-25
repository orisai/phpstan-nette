<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Nette\Application\Request as ApplicationRequest;
use Nette\Application\UI\Presenter;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\ChoiceControl;
use Nette\Forms\Controls\MultiChoiceControl;
use Nette\Forms\Controls\TextInput;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Nette\Utils\Html;
use OriPhpstan\Nette\Component\Adds\NetteDataGetters;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Doubles\Component\TypedAdds\TypedAddsInput;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParitySubmittedForm;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function is_iterable;

// Nette's data getters (NetteDataGetters, ruling of 2026-11-25) on the installed lines: each listed method exists where
// the table names it and declares no component return type, and what each really returns for present, absent and
// submitted values is never a component.
final class NetteDataGettersParityTest extends PHPStanTestCase
{

	use VersionGroupGate;

	// A listed method declared by nette subclasses of the listed class only.
	private const DECLARED_BY = [
		'Nette\Forms\Controls\BaseControl::getrawvalue' => [ChoiceControl::class, MultiChoiceControl::class],
	];

	public function testEveryListedMethodExistsAndDeclaresNoComponent(): void
	{
		$reflectionProvider = self::createReflectionProvider();
		foreach (NetteDataGetters::METHODS as $className => $methods) {
			self::assertTrue($reflectionProvider->hasClass($className), $className);
			foreach ($methods as $method) {
				foreach (self::DECLARED_BY[$className . '::' . $method] ?? [$className] as $declaring) {
					$class = $reflectionProvider->getClass($declaring);
					self::assertTrue($class->hasNativeMethod($method), $declaring . '::' . $method . '()');
					$type = $class->getNativeMethod($method)->getVariants()[0]->getReturnType();
					foreach ($type->getObjectClassNames() as $returned) {
						self::assertFalse(
							$reflectionProvider->getClass($returned)->is(IComponent::class),
							$declaring . '::' . $method . '() returns ' . $returned,
						);
					}

					self::assertTrue(
						NetteDataGetters::returnsData($class, $method),
						$declaring . '::' . $method . '()',
					);
				}
			}
		}

		self::assertTrue(NetteDataGetters::readsData($reflectionProvider->getClass(TextInput::class), 'value'));
		self::assertTrue(NetteDataGetters::returnsData($reflectionProvider->getClass(Html::class), 'getTitle'));
		self::assertFalse(NetteDataGetters::returnsData($reflectionProvider->getClass(Html::class), 'setTitle'));
		self::assertFalse(
			NetteDataGetters::returnsData($reflectionProvider->getClass(Presenter::class), 'getPresenter'),
		);
		self::assertFalse(
			NetteDataGetters::returnsData($reflectionProvider->getClass(TypedAddsInput::class), 'getValue'),
			'a first-party override',
		);
		self::assertFalse(NetteDataGetters::readsData($reflectionProvider->getClass(TypedAddsInput::class), 'value'));
	}

	public function testFormGettersGiveData(): void
	{
		foreach ([null, ['text' => 'a', 'check' => 'on', 'select' => 'b', 'multi' => ['a', 'c'], 'box' => ['x' => '1']]] as $data) {
			$form = new ParitySubmittedForm($data);
			$form->addText('text');
			$form->addCheckbox('check');
			$form->addSelect('select', null, ['a' => 'A', 'b' => 'B']);
			$form->addMultiSelect('multi', null, ['a' => 'A', 'c' => 'C']);
			$form->addUpload('upload');
			$form->addContainer('box')->addText('x');
			$form->addSubmit('send');
			$form->onSuccess[] = static function (): void {
			};
			$form->onError[] = static function (): void {
			};
			$form->fireEvents();

			foreach ($form->getControls() as $control) {
				self::assertData($control->getValue());
				if ($control instanceof BaseControl) {
					self::assertData($control->value);
				}

				if ($control instanceof ChoiceControl || $control instanceof MultiChoiceControl) {
					self::assertData($control->getRawValue());
				}
			}

			self::assertData($form->getHttpData());
			self::assertData($form->getValues());
			self::assertData($form->getUntrustedValues());
			self::assertData($form->getUnsafeValues(null)); // @phpstan-ignore method.deprecated
		}
	}

	public function testHtmlHttpAndApplicationGettersGiveData(): void
	{
		$element = Html::el('a', ['title' => 'T', 'href' => '/x'])->setText('t');
		foreach ([$element->getText(), $element->getHtml(), $element->getAttribute(
			'title',
		), $element->getName()] as $value) {
			self::assertData($value);
		}

		self::assertData($element->getTitle());
		self::assertData($element->getMissing());

		$request = new Request(
			new UrlScript('https://example.com/?q=1'),
			['p' => ['v']],
			[],
			['c' => 'k'],
			['h' => 'v'],
		);
		foreach (
			[
				$request->getQuery('q'),
				$request->getQuery(),
				$request->getPost('p'),
				$request->getPost('missing'),
				$request->getPost(),
				$request->getFile('f'),
				$request->getFiles(),
				$request->getCookie('c'),
				$request->getCookies(),
				$request->getHeader('h'),
				$request->getHeaders(),
				$request->getUrl(),
				$request->getMethod(),
				$request->getRawBody(),
				$request->getRemoteAddress(),
			] as $value
		) {
			self::assertData($value);
		}

		$applicationRequest = new ApplicationRequest('Home', 'GET', ['id' => 1], ['p' => 'v']);
		self::assertData($applicationRequest->getParameter('id'));
		self::assertData($applicationRequest->getParameter('missing'));
		self::assertData($applicationRequest->getParameters());
		self::assertData($applicationRequest->getPost());
		self::assertData($applicationRequest->getFiles());
		self::assertData($applicationRequest->getMethod());

		$presenter = new class extends Presenter {

		};
		$presenter->loadState(['id' => '5']);
		self::assertData($presenter->getParameter('id'));
		self::assertData($presenter->getParameter('missing'));
		self::assertData($presenter->getParameters());
	}

	/**
	 * @param mixed $value
	 */
	private static function assertData($value): void
	{
		self::assertNotInstanceOf(IComponent::class, $value);
		foreach (is_iterable($value) ? $value : [] as $item) {
			self::assertData($item);
		}
	}

}
