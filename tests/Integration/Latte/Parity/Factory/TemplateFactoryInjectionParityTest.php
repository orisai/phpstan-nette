<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory;

use Latte\Engine;
use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\TemplateFactory;
use Nette\Http\Request;
use Nette\Http\Response;
use Nette\Http\UrlScript;
use Nette\Security\User;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Latte\Includes\FactoryProvidedVars;
use ReflectionClass;
use ReflectionProperty;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures\ParityEveryKeyTemplate;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures\ParityFlashlessTemplate;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures\ParityTemplateVariablePresenter;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Factory\Fixtures\ParityTypedFlashesTemplate;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\FixtureBridgeLatteFactory;
use TypeError;
use function array_key_exists;
use function array_keys;
use function call_user_func_array;
use function property_exists;
use function sort;

/**
 * The rules FactoryProvidedVars applies to whether a template variable exists and with what value, against the
 * installed nette/application.
 */
final class TemplateFactoryInjectionParityTest extends BaseTestCase
{

	/** A null-valued factory key is not written, yet stays a template parameter holding its untyped default null. */
	public function testFactoryLeavesEveryNullValuedKeyAtItsPropertyDefault(): void
	{
		$parameters = $this->factory()->createTemplate()->getParameters();

		// 3.2 types the same properties and leaves them uninitialized, so the unwritten keys are
		// absent rather than null - FactoryProvidedVars' isInitialized gate.
		if (self::typedDefaultTemplate()) {
			self::assertSame(['flashes'], $this->sortedKeys($parameters));

			return;
		}

		self::assertSame(
			['basePath', 'baseUrl', 'control', 'flashes', 'presenter', 'user'],
			$this->sortedKeys($parameters),
		);
		self::assertNull($parameters['user']);
		self::assertNull($parameters['baseUrl']);
		self::assertNull($parameters['basePath']);
		self::assertNull($parameters['control']);
		self::assertNull($parameters['presenter']);
	}

	/**
	 * The createTemplate() argument, not the renderer's type, decides $control; $presenter stays null for a detached
	 * control.
	 */
	public function testControlIsWrittenOnlyWhenCreateTemplateReceivesOne(): void
	{
		$control = new class extends Control {

		};

		$parameters = $this->factory()->createTemplate($control)->getParameters();

		self::assertSame($control, $parameters['control']);
		if (self::typedDefaultTemplate()) {
			self::assertArrayNotHasKey('presenter', $parameters);
		} else {
			self::assertNull($parameters['presenter']);
		}
	}

	/** $flashes is always written: without a presenter its value is [], never null. */
	public function testFlashesIsAlwaysWrittenBecauseItsValueIsNeverNull(): void
	{
		self::assertSame([], $this->factory()->createTemplate()->getParameters()['flashes']);
	}

	/** A template class declaring no $flashes never receives one. */
	public function testUndeclaredKeyIsNeverInjected(): void
	{
		$parameters = $this->factory()->createTemplate(null, ParityFlashlessTemplate::class)->getParameters();

		self::assertFalse(array_key_exists('flashes', $parameters));
		self::assertSame(['declared'], $this->sortedKeys($parameters));
	}

	/** A template built without the factory still exports every untyped declared property as a parameter. */
	public function testManuallyConstructedTemplateStillExportsEveryDeclaredProperty(): void
	{
		$parameters = (new DefaultTemplate(new Engine()))->getParameters();

		if (self::typedDefaultTemplate()) {
			self::assertSame(['flashes'], $this->sortedKeys($parameters));
			self::assertSame([], $parameters['flashes']);

			return;
		}

		self::assertSame(
			['basePath', 'baseUrl', 'control', 'flashes', 'presenter', 'user'],
			$this->sortedKeys($parameters),
		);
		self::assertNull($parameters['user']);
		// ... and the one key that survives it is the one carrying a non-null property default,
		// which is exactly the condition FactoryProvidedVars::certaintyOf() requires before calling
		// a variable definitely present.
		self::assertSame([], $parameters['flashes']);
	}

	/**
	 * nette/application 3.1 writes a value a typed property cannot hold and PHP throws; 3.2 skips the write, keeping
	 * the default or leaving it uninitialized.
	 */
	public function testInjectionIgnoresPropertyTypeCompatibility(): void
	{
		if (self::typedDefaultTemplate()) {
			self::assertSame(
				0,
				$this->factory()->createTemplate(null, ParityTypedFlashesTemplate::class)->getParameters()['flashes'],
			);

			return;
		}

		$this->expectException(TypeError::class);

		$this->factory()->createTemplate(null, ParityTypedFlashesTemplate::class);
	}

	// #[TemplateVariable] (3.2+): Presenter::sendTemplate() copies the public properties carrying it
	// that are initialized - an uninitialized typed one is left out, which FactoryProvidedVars does not
	// model (initialization is runtime state) and claims as present with its declared type.

	public function testTemplateVariablesAreThePublicInitializedAttributedProperties(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/application', '>=3.2');
		$presenter = new ParityTemplateVariablePresenter();

		$names = ParityTemplateVariablePresenter::getReflection()->getTemplateVariables(
			$presenter,
		);
		sort($names);

		self::assertSame(['initialized', 'nullable'], $names);
	}

	/** The keys a fully supplied factory writes are the properties TemplateUsageProvider marks as written. */
	public function testTheFactoryWritesExactlyTheVariablesMarkedAsWritten(): void
	{
		$request = new Request(new UrlScript('http://x/'));
		$factory = new TemplateFactory(new FixtureBridgeLatteFactory(), $request, $this->user());
		$presenter = new class extends Presenter {

		};
		// nette/application 3.2 dropped the first three parameters of injectPrimary().
		$primary = self::typedDefaultTemplate()
			? [$request, new Response()]
			: [null, null, null, $request, new Response()];
		call_user_func_array([$presenter, 'injectPrimary'], $primary);

		$template = $factory->createTemplate($presenter, ParityEveryKeyTemplate::class);
		$written = [];
		foreach ($template->getParameters() as $name => $value) {
			if ($value !== null) {
				$written[] = $name;
			}
		}

		$expected = FactoryProvidedVars::VARIABLES;
		sort($expected);
		sort($written);
		self::assertSame($expected, $written);
	}

	/** TemplateFactory keeps the private $user and $httpRequest the wiring read takes out of the compiled container. */
	public function testFactoryKeepsThePrivateDependencyNamesTheWiringReadDependsOn(): void
	{
		foreach (
			[
				TemplateFactoryDefaultResolver::KEY_USER,
				TemplateFactoryDefaultResolver::KEY_HTTP_REQUEST,
			] as $name
		) {
			self::assertTrue(property_exists(TemplateFactory::class, $name), $name);
		}
	}

	/** Reading the dependencies back off the installed factory reports what the container supplied. */
	public function testSuppliedDependenciesAreReadableBackOffTheFactoryInstance(): void
	{
		$user = $this->user();
		$factory = new TemplateFactory(new FixtureBridgeLatteFactory(), new Request(new UrlScript('http://x/')), $user);

		self::assertSame($user, $this->readPrivate($factory, TemplateFactoryDefaultResolver::KEY_USER));
		self::assertInstanceOf(
			Request::class,
			$this->readPrivate($factory, TemplateFactoryDefaultResolver::KEY_HTTP_REQUEST),
		);
		self::assertNull($this->readPrivate($this->factory(), TemplateFactoryDefaultResolver::KEY_USER));
	}

	/**
	 * @return mixed
	 */
	private function readPrivate(TemplateFactory $factory, string $name)
	{
		$property = new ReflectionProperty(TemplateFactory::class, $name);
		$property->setAccessible(true);

		return $property->getValue($factory);
	}

	private function user(): User
	{
		return (new ReflectionClass(User::class))->newInstanceWithoutConstructor();
	}

	private function factory(): TemplateFactory
	{
		return new TemplateFactory(new FixtureBridgeLatteFactory());
	}

	private static function typedDefaultTemplate(): bool
	{
		return InstalledVersionsGuard::satisfies('nette/application', '>=3.2');
	}

	/**
	 * @param array<string, mixed> $parameters
	 * @return list<string>
	 */
	private function sortedKeys(array $parameters): array
	{
		$keys = array_keys($parameters);
		sort($keys);

		return $keys;
	}

}
