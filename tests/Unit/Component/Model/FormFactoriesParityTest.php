<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Model;

use Closure;
use Nette\ComponentModel\IContainer;
use Nette\Forms\Container;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;
use Nette\Forms\Rules;
use OriPhpstan\Nette\Component\Model\FormFactories;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Unit\Component\Model\Fixtures\FormFactoriesProbeContainer;
use Throwable;
use function get_class;
use function is_object;
use function iterator_to_array;
use function method_exists;
use function ob_end_clean;
use function ob_start;
use function spl_object_id;
use function strtolower;

// What FormFactories states, run on the installed nette/forms: each factory adds one child of its class under the name
// it is given (Form::addProtection() under the protector's name) and returns it, also called on a subclass, and every
// claimed method of a form, a container, each control a factory creates and the rules changes no child of the form
// and returns its receiver where the model says so.
final class FormFactoriesParityTest extends BaseTestCase
{

	private static ?Form $lastForm = null;

	public function testEveryFactoryAddsAChildOfItsClassUnderTheNameAndReturnsIt(): void
	{
		$checked = 0;
		foreach (FormFactories::FACTORIES as $method => $class) {
			if (!method_exists(Container::class, $method)) {
				continue;
			}

			foreach ([new Form(), new Container(), new FormFactoriesProbeContainer()] as $container) {
				$created = (new ReflectionMethod($container, $method))->invoke($container, 'child');
				self::assertSame($class, get_class($created), $method);
				self::assertSame($created, $container->getComponent('child', false), $method);
				self::assertSame(['child'], self::names($container), $method);
				$checked++;
			}

			self::assertNotNull(FormFactories::factory(new ReflectionMethod(Container::class, $method)), $method);
		}

		self::assertGreaterThan(40, $checked);
	}

	/**
	 * @runInSeparateProcess
	 */
	public function testTheProtectionIsAddedUnderTheProtectorName(): void
	{
		$form = new Form();
		$form->addText('first');
		// @phpstan-ignore method.deprecated
		$created = $form->addProtection();

		self::assertSame($created, $form->getComponent(FormFactories::PROTECTOR_NAME, false));
		self::assertSame([FormFactories::PROTECTOR_NAME, 'first'], self::names($form));
		self::assertNotNull(FormFactories::factory(new ReflectionMethod(Form::class, 'addProtection')));
	}

	public function testAddComponentAddsTheComponentAndReturnsTheContainer(): void
	{
		$container = new Container();
		$added = new TextInput();

		self::assertSame($container, $container->addComponent($added, 'child'));
		self::assertSame($added, $container->getComponent('child'));
		self::assertTrue(FormFactories::addsComponent(new ReflectionMethod(Container::class, 'addComponent')));
	}

	// The model takes only a string literal as the name; a container added under an integer is held under its string.
	public function testAContainerAddedUnderAnIntegerIsHeldUnderItsString(): void
	{
		$form = new Form();
		$created = $form->addContainer(0);

		// @phpstan-ignore orisai.nette.forms.unknownAccess
		self::assertSame($created, $form->getComponent('0'));
	}

	public function testEveryClaimedMethodChangesNoChildAndReturnsItsReceiverWhereTheModelSays(): void
	{
		$receivers = [
			Form::class => static fn (): Form => self::populated(),
			Container::class => static function (): Container {
				$box = self::populated()->getComponent('box');
				self::assertInstanceOf(Container::class, $box);

				return $box;
			},
			Rules::class => static fn (): Rules => self::control(self::populated(), 'addtext')->getRules(),
		];
		foreach (FormFactories::FACTORIES as $method => $class) {
			if ($method !== 'addcontainer' && method_exists(Container::class, $method)) {
				$receivers[$class] = static fn (): object => self::control(self::populated(), $method);
			}
		}

		$run = 0;
		foreach ($receivers as $class => $create) {
			foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
				if (
					$method->isStatic()
					|| !FormFactories::claims($method)
					|| FormFactories::factory($method) !== null
				) {
					continue;
				}

				$receiver = $create();
				$form = $receiver instanceof Rules
					? null
					: ($receiver instanceof Form ? $receiver : $receiver->lookup(
						Form::class,
					));
				$form ??= self::$lastForm;
				$before = self::tree($form);
				$arguments = self::arguments($method);
				if ($arguments === null) {
					continue;
				}

				ob_start();
				try {
					$result = $method->invokeArgs($receiver, $arguments);
				} catch (Throwable $e) {
					continue;
				} finally {
					ob_end_clean();
				}

				$run++;
				$key = $class . '::' . $method->getName();
				self::assertSame($before, self::tree($form), $key);
				if (FormFactories::returnsReceiver($method)) {
					self::assertSame($receiver, $result, $key);
				} elseif (is_object($result)) {
					self::assertNotSame($receiver, $result, $key);
				}
			}
		}

		self::assertGreaterThan(300, $run);
	}

	private static function populated(): Form
	{
		$form = new Form();
		$form->addText('text');
		$form->addContainer('box')->addText('inner');
		self::$lastForm = $form;

		return $form;
	}

	private static function control(Form $form, string $factory): BaseControl
	{
		$control = (new ReflectionMethod($form, $factory))->invoke($form, 'probe');
		self::assertInstanceOf(BaseControl::class, $control);

		return $control;
	}

	/**
	 * @return list<mixed>|null
	 */
	private static function arguments(ReflectionMethod $method): ?array
	{
		$arguments = [];
		foreach ($method->getParameters() as $parameter) {
			if ($parameter->isOptional()) {
				break;
			}

			$value = self::sample($parameter->getType());
			if ($value === false && !self::allows($parameter->getType(), 'bool')) {
				return null;
			}

			$arguments[] = $value;
		}

		return $arguments;
	}

	/**
	 * @return mixed
	 */
	private static function sample(?ReflectionType $type)
	{
		if ($type === null || self::allows($type, 'mixed') || ($type->allowsNull() && !self::allows($type, 'string'))) {
			return null;
		}

		foreach (['string' => 'x', 'int' => 1, 'float' => 1.0, 'bool' => true, 'array' => [], 'iterable' => []] as $name => $value) {
			if (self::allows($type, $name)) {
				return $value;
			}
		}

		if (self::allows($type, 'callable') || self::allows($type, Closure::class)) {
			return static fn (): bool => true;
		}

		return false;
	}

	private static function allows(?ReflectionType $type, string $name): bool
	{
		$types = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];
		foreach ($types as $inner) {
			if ($inner instanceof ReflectionNamedType && strtolower($inner->getName()) === strtolower($name)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return list<string>
	 */
	private static function names(IContainer $container): array
	{
		$names = [];
		foreach (iterator_to_array($container->getComponents()) as $name => $_) {
			$names[] = (string) $name;
		}

		return $names;
	}

	/**
	 * @return array<string, int>
	 */
	private static function tree(?IContainer $container, string $prefix = ''): array
	{
		if ($container === null) {
			return [];
		}

		$tree = [];
		foreach (iterator_to_array($container->getComponents()) as $name => $child) {
			$tree[$prefix . $name] = spl_object_id($child);
			if ($child instanceof IContainer) {
				$tree += self::tree($child, $prefix . $name . '-');
			}
		}

		return $tree;
	}

}
