<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Attachment;

use ArrayAccess as PhpArrayAccess;
use Nette\Application\UI\Component as UiComponent;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;
use Nette\Application\UI\Multiplier;
use Nette\Application\UI\Presenter;
use Nette\ComponentModel\ArrayAccess;
use Nette\ComponentModel\Component;
use Nette\ComponentModel\Container;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Container as FormsContainer;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form as NetteForm;
use Nette\InvalidStateException;
use Nette\Utils\FileSystem;
use Nette\Utils\ObjectHelpers;
use OriPhpstan\Nette\Component\Attachment\ParentAccessors;
use OriPhpstan\Nette\Component\Model\AttachmentTransitions;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use function array_keys;
use function array_merge;
use function array_slice;
use function count;
use function explode;
use function implode;
use function preg_match;
use function restore_error_handler;
use function set_error_handler;
use function sort;
use const E_USER_DEPRECATED;

/**
 * Pins the installed component-model methods the attachment transitions name: their existence, which argument carries
 * the component, getComponent() throwing by default and setParent()'s parameters.
 */
final class ComponentModelApiFreshnessTest extends BaseTestCase
{

	/**
	 * The classes a lookup-backed accessor can be declared on; Form and Presenter contribute no entry, each overriding
	 * an accessor, and stay in so an override turned back into a lookup fails.
	 */
	private const ACCESSOR_CLASSES = [
		Component::class,
		BaseControl::class,
		FormsContainer::class,
		NetteForm::class,
		UiComponent::class,
		UiForm::class,
		Presenter::class,
	];

	public function testTheContainerMethodsTheTransitionsNameStillExist(): void
	{
		self::assertTrue(
			(new ReflectionMethod(Container::class, AttachmentTransitions::ADD_COMPONENT))->isPublic(),
		);
		self::assertTrue(
			(new ReflectionMethod(Container::class, AttachmentTransitions::REMOVE_COMPONENT))->isPublic(),
		);
		self::assertTrue(
			(new ReflectionMethod(Container::class, AttachmentTransitions::GET_COMPONENT))->isPublic(),
		);
		self::assertTrue(
			(new ReflectionMethod(Component::class, AttachmentTransitions::SET_PARENT))->isPublic(),
		);
	}

	/**
	 * Each modelled component-model and nette/application method moving a parent is a transition of the attachment
	 * domain or reviewed as moving no component a traced body creates.
	 */
	public function testEveryModelledMethodMovingAParentIsReviewed(): void
	{
		$moving = [];
		foreach ([Component::class, Container::class, UiComponent::class, Control::class, Presenter::class] as $class) {
			foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
				$file = $method->getFileName();
				if ($file === false) {
					continue;
				}

				$source = implode('', array_slice(
					explode("\n", FileSystem::read($file)),
					(int) $method->getStartLine() - 1,
					(int) $method->getEndLine() - (int) $method->getStartLine() + 1,
				));
				$pattern = '~->parent\s*=|setParent\(|addComponent\(|removeComponent\(|->components\[[^\]]*\]\s*=|unset\(\$this->components~';
				if (preg_match($pattern, $source) === 1) {
					$moving[$method->getName()] = true;
				}
			}
		}

		$names = array_keys($moving);
		sort($names);
		self::assertSame(
			['__clone', 'addComponent', 'getComponent', 'offsetSet', 'offsetUnset', 'removeComponent', 'run', 'setParent'],
			$names,
		);
	}

	/** Argument 0 is the component of addComponent() and removeComponent(); addComponent()'s name is argument 1. */
	public function testTheComponentIsTheFirstArgumentOfAddAndRemove(): void
	{
		self::assertSame('component', $this->parameterName(Container::class, AttachmentTransitions::ADD_COMPONENT, 0));
		self::assertSame('name', $this->parameterName(Container::class, AttachmentTransitions::ADD_COMPONENT, 1));
		self::assertSame(
			'component',
			$this->parameterName(Container::class, AttachmentTransitions::REMOVE_COMPONENT, 0),
		);
	}

	/** A one-argument getComponent() throws on a missing component instead of returning null. */
	public function testGetComponentStillThrowsByDefault(): void
	{
		$method = new ReflectionMethod(Container::class, AttachmentTransitions::GET_COMPONENT);
		$parameters = $method->getParameters();

		self::assertCount(2, $parameters);
		self::assertSame('name', $parameters[0]->getName());
		self::assertSame('throw', $parameters[1]->getName());
		self::assertTrue($parameters[1]->isDefaultValueAvailable());
		self::assertTrue($parameters[1]->getDefaultValue());
	}

	/**
	 * createComponent() dispatches on `createComponent<Ucname>` and skips a name that is already capitalised, both read
	 * from the installed body.
	 */
	public function testCreateComponentStillDispatchesOnTheUcfirstFactoryConvention(): void
	{
		$withFactory = new class extends Container implements PhpArrayAccess {

			use ArrayAccess;

			protected function createComponentSub(): Container
			{
				return new Container();
			}

		};

		self::assertSame(
			'createComponentSub',
			ContainerLazyRead::factoryMethodFor('sub'),
			'the convention the proof is derived from',
		);

		// Array access rather than the method spelling, which the project's own rule forbids:
		// offsetGet() delegates to getComponent() outright and offsetExists() to its no-throw form, so
		// the lazy block under test is the same one either way.
		self::assertInstanceOf(Container::class, $withFactory['sub']);
		self::assertSame(['sub'], $this->childNames($withFactory), 'the read ATTACHED, it did not only return');

		// ucfirst($name) === $name, so createComponent() consults no factory at all and the read
		// attaches nothing although a same-named factory is declared one line up.
		self::assertFalse(isset($withFactory['Sub']));
		self::assertSame(['sub'], $this->childNames($withFactory));
	}

	public function testOnlyTheConventionClassesDispatchOnTheFactoryConvention(): void
	{
		foreach (ContainerLazyRead::CONVENTION_CLASSES as $class) {
			self::assertSame($class, (new ReflectionMethod($class, 'createComponent'))->getDeclaringClass()->getName());
		}

		$multiplier = new Multiplier(static fn (): Control => new class extends Control {

		});

		// @phpstan-ignore orisai.nette.component.possiblyNoSuchComponent, orisai.nette.component.possiblyNoSuchComponent
		self::assertSame($multiplier->getComponent('Sub'), $multiplier['Sub']);
		self::assertSame(['Sub'], $this->childNames($multiplier), 'an override creates what no factory method names');
		self::assertSame(Certainty::UNKNOWN, ContainerLazyRead::factoryOf(new ReflectionClass($multiplier), 'Sub'));
	}

	/** With no factory for the name, createComponent() hands back null and the read adds nothing. */
	public function testAReadWithNoFactoryAttachesNothing(): void
	{
		$bare = new class extends Container implements PhpArrayAccess {

			use ArrayAccess;

		};

		self::assertFalse(isset($bare['sub']));
		self::assertSame([], $this->childNames($bare));
	}

	/** offsetExists() runs the factory, so `isset($container['x'])` is true for a name a factory creates. */
	public function testAnExistenceCheckRunsTheFactoryAndSoAnswersTrue(): void
	{
		$withFactory = new class extends Container implements PhpArrayAccess {

			use ArrayAccess;

			public int $factoryRuns = 0;

			protected function createComponentSub(): Container
			{
				$this->factoryRuns++;

				return new Container();
			}

		};

		// @phpstan-ignore orisai.nette.component.constantExistenceCheck
		self::assertTrue(isset($withFactory['sub']), 'the check answers TRUE for a name only a factory can supply');
		self::assertSame(1, $withFactory->factoryRuns, 'and it answered true by RUNNING the factory');
		self::assertSame(['sub'], $this->childNames($withFactory), 'which attached the child as a side effect');

		// The always-FALSE half: neither held nor buildable.
		self::assertFalse(isset($withFactory['nope']));
		self::assertSame(['sub'], $this->childNames($withFactory));

		// A child already held skips the lazy block outright, so no factory runs for it. Read
		// through offsetGet rather than a second isset, which PHPStan's own isset.offset check
		// would report as narrowed by the first one.
		self::assertInstanceOf(Container::class, $withFactory['sub']);
		self::assertSame(1, $withFactory->factoryRuns);
	}

	/**
	 * The separator ContainerLazyRead refuses a name on rather than splitting it: getComponent()
	 * explodes on it and applies the lazy block to the first segment only.
	 */
	public function testTheNameSeparatorIsStillTheOneJoinedNamesAreRefusedOn(): void
	{
		self::assertSame('-', IComponent::NameSeparator);
	}

	/**
	 * setParent() takes the parent first and nullably, and the null spelling is the detach. The
	 * transitions read a literal `null` there and claim No from it.
	 */
	public function testSetParentTakesANullableParentFirst(): void
	{
		$parameters = (new ReflectionMethod(Component::class, AttachmentTransitions::SET_PARENT))->getParameters();

		self::assertGreaterThanOrEqual(1, count($parameters));
		self::assertSame('parent', $parameters[0]->getName());

		$type = $parameters[0]->getType();
		self::assertInstanceOf(ReflectionNamedType::class, $type);
		self::assertTrue($type->allowsNull());
	}

	/**
	 * Each table accessor throws on a really detached component, checked by calling it: getPresenter() of
	 * nette/application 3.1 takes its parameter through func_get_arg(0).
	 *
	 * @dataProvider provideThrowingAccessors
	 */
	public function testEachThrowingAccessorReallyThrowsOnADetachedComponent(
		string $declaringClass,
		string $method,
		?int $throwArgument
	): void
	{
		$component = $this->detachedInstanceOf($declaringClass);
		if ($component === null) {
			// Nette\Application\UI\Form is the one entry with no constructible stand-in: the
			// project's own architecture rule forbids constructing it, so its half of the gate is
			// the source-level pin below.
			self::assertSame(UiForm::class, $declaringClass);

			return;
		}

		// Whatever sits before $throw is a type to look for, and null - the topmost ancestor - is
		// the one every entry accepts.
		$leading = [];
		for ($position = 0; $position < ($throwArgument ?? 0); $position++) {
			$leading[] = null;
		}

		$threw = false;
		try {
			$component->$method(...$leading);
		} catch (InvalidStateException $e) {
			$threw = true;
		}

		self::assertTrue($threw, "$declaringClass::$method() no longer throws on a detached component");

		if ($throwArgument === null) {
			self::assertNull(
				ParentAccessors::noThrowSpelling($method),
				"$method() takes no \$throw, so it must offer no no-throw spelling",
			);

			return;
		}

		// @ because getPresenter()'s $throw is deprecated as well as invisible.
		self::assertNull(
			@$component->$method(...array_merge($leading, [false])),
			"$method() with \$throw false must answer null",
		);
	}

	/**
	 * The second table, behaviourally: each method throws on a detached component, and its installed body calls the
	 * accessor the tip names.
	 *
	 * @param class-string $declaringClass
	 *
	 * @dataProvider provideThroughAccessor
	 */
	public function testEachMethodThrowingThroughAnAccessorReallyThrowsOnADetachedComponent(
		string $declaringClass,
		string $method,
		string $accessor
	): void
	{
		$component = new class extends Control {

		};
		self::assertInstanceOf($declaringClass, $component);

		$threw = false;
		try {
			$component->$method('this');
		} catch (InvalidStateException $e) {
			$threw = true;
		}

		self::assertTrue($threw, "$declaringClass::$method() no longer throws on a detached component");
		self::assertStringContainsString($accessor . '(', $this->sourceOf($declaringClass, $method));
	}

	/**
	 * @return iterable<string, array{class-string, string, string}>
	 */
	public function provideThroughAccessor(): iterable
	{
		foreach (ParentAccessors::allThroughAccessor() as $entry) {
			yield $entry[0] . '::' . $entry[1] => $entry;
		}
	}

	/**
	 * @return iterable<string, array{string, string, int|null}>
	 */
	public function provideThrowingAccessors(): iterable
	{
		foreach (ParentAccessors::all() as $entry) {
			yield $entry[0] . '::' . $entry[1] => $entry;
		}
	}

	/**
	 * Every table entry reaches lookup(), read from the installed body; the only check of
	 * Nette\Application\UI\Form::getPresenter(), which cannot be constructed here.
	 *
	 * @dataProvider provideThrowingAccessors
	 */
	public function testEachThrowingAccessorStillRoutesThroughLookup(
		string $declaringClass,
		string $method,
		?int $throwArgument
	): void
	{
		$body = $this->sourceOf($declaringClass, $method);

		if ($this->isTheRootLookup($declaringClass, $method)) {
			// It does not reach lookup(), it IS lookup: the throw itself, guarded by $throw.
			self::assertStringContainsString('throw new Nette\InvalidStateException', $body);
			self::assertStringContainsString('if ($throw && ', $body);

			return;
		}

		self::assertMatchesRegularExpression(
			'~lookup(Path)?\(~',
			$body,
			"$declaringClass::$method() no longer reaches lookup()",
		);
		self::assertStringNotContainsString(
			'return $this;',
			$body,
			"$declaringClass::$method() answers itself now, so it cannot throw",
		);
	}

	/**
	 * The accessor classes hold no public method reaching lookup() beyond the table and those passing $throw false;
	 * Component::lookup() itself is named, not scanned.
	 */
	public function testNoLookupBackedAccessorIsMissingFromTheTable(): void
	{
		$notAlwaysThrowing = [
			// hands lookup() a hardcoded false
			UiComponent::class . '::getPresenterIfExists',
			UiComponent::class . '::hasPresenter',
			UiForm::class . '::getPresenterIfExists',
			UiForm::class . '::hasPresenter',
			// looks up on its ARGUMENT, so it says nothing about its own receiver
			Presenter::class . '::isSignalReceiver',
			// reaches lookupPath() only when the html attribute it prefers is unset, and whether it
			// is set is not a question about attachment - so a report would be a Maybe
			BaseControl::class . '::getHtmlName',
			BaseControl::class . '::getHtmlId',
		];
		if (!InstalledVersionsGuard::satisfies('nette/component-model', '>=4.0.2')) {
			// hands lookup() a hardcoded false; from 4.0.2 it walks the ancestors itself and never throws
			$notAlwaysThrowing[] = Component::class . '::monitor';
		}

		$tabled = [];
		foreach (ParentAccessors::all() as $entry) {
			$tabled[] = $entry[0] . '::' . $entry[1];
		}

		$found = [];
		foreach (self::ACCESSOR_CLASSES as $class) {
			foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
				$name = $method->getName();
				if ($method->getDeclaringClass()->getName() !== $class) {
					continue;
				}

				if (
					$this->isTheRootLookup($class, $name)
					|| preg_match('~lookup(Path)?\(~', $this->sourceOf($class, $name)) === 1
				) {
					$found[] = $class . '::' . $name;
				}
			}
		}

		sort($found);
		$expected = array_merge($tabled, $notAlwaysThrowing);
		sort($expected);

		self::assertSame(
			$expected,
			$found,
			'a lookup-backed accessor appeared or disappeared: add it to ParentAccessors, or to this '
			. 'test\'s no-throw list with the reason it cannot throw',
		);
	}

	private function parameterName(string $class, string $method, int $index): ?string
	{
		$parameters = (new ReflectionMethod($class, $method))->getParameters();

		return isset($parameters[$index]) ? $parameters[$index]->getName() : null;
	}

	/**
	 * A component of the given declaring class with no parent, or null where the project's own
	 * architecture rules forbid constructing one.
	 */
	private function detachedInstanceOf(string $declaringClass): ?IComponent
	{
		if ($declaringClass === UiComponent::class) {
			return new class extends Control {

			};
		}

		if ($declaringClass === FormsContainer::class) {
			return new FormsContainer();
		}

		if ($declaringClass === UiForm::class) {
			return null;
		}

		// Component and BaseControl alike: a TextInput is both, and nothing has added it.
		return new TextInput();
	}

	private function isTheRootLookup(string $class, string $method): bool
	{
		return $class === Component::class && $method === ParentAccessors::LOOKUP;
	}

	private function sourceOf(string $class, string $method): string
	{
		$reflection = new ReflectionMethod($class, $method);
		$lines = explode("\n", FileSystem::read((string) $reflection->getFileName()));
		$start = (int) $reflection->getStartLine();

		return implode("\n", array_slice($lines, $start, (int) $reflection->getEndLine() - $start));
	}

	/**
	 * @return list<string>
	 */
	private function childNames(Container $container): array
	{
		$names = [];
		foreach ($container->getComponents() as $name => $_component) {
			$names[] = (string) $name;
		}

		return $names;
	}

	/**
	 * @param class-string $class
	 *
	 * @dataProvider provideMagicPropertiesReadingAThrowingAccessor
	 */
	public function testAMagicPropertyReadsTheGetterNetteNamesAndThrowsOnADetachedComponent(
		string $class,
		string $property,
		string $getter
	): void
	{
		// @phpstan-ignore staticMethod.internal
		$magic = ObjectHelpers::getMagicProperties($class)[$property] ?? null;
		self::assertNotNull($magic, "$class::\$$property is no magic property of nette/utils any more");
		self::assertSame($getter[0] === 'g', ($magic & 0b0010) !== 0);

		$threw = false;
		set_error_handler(static fn (): bool => true, E_USER_DEPRECATED);
		try {
			$object = $class === Control::class ? new class extends Control {

			} : new $class();
			// @phpstan-ignore property.dynamicName, expr.resultUnused
			$object->$property;
		} catch (InvalidStateException $e) {
			$threw = true;
		} finally {
			restore_error_handler();
		}

		self::assertTrue($threw, "$class::\$$property no longer throws on a detached component");
	}

	/**
	 * @return iterable<string, array{class-string, string, string}>
	 */
	public static function provideMagicPropertiesReadingAThrowingAccessor(): iterable
	{
		yield 'presenter' => [Control::class, 'presenter', 'getPresenter'];
		yield 'linkCurrent' => [Control::class, 'linkCurrent', 'isLinkCurrent'];
		yield 'control form' => [TextInput::class, 'form', 'getForm'];
		yield 'container form' => [FormsContainer::class, 'form', 'getForm'];
	}

}
