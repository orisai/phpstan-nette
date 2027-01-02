<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree;

use Nette\Application\UI\Multiplier;
use Nette\ComponentModel\Container;
use Nette\InvalidArgumentException;
use Nette\InvalidStateException;
use Nette\UnexpectedValueException;
use PHPUnit\Framework\TestCase;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures\TreeDirectFactoryContainer;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures\TreeProbeChild;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures\TreeProbeContainer;
use Tests\OriPhpstan\Nette\Toolkit\UnderPresenter;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Throwable;
use function get_class;

/**
 * What the component tree model takes from nette/component-model's lazy read, checked on the installed line: factory
 * runs, missing names, overrides and later adds and removals.
 */
final class ComponentTreeRuntimeParityTest extends TestCase
{

	use VersionGroupGate;

	public function testTheFactoryRunsOnceAndItsComponentIsHeld(): void
	{
		$container = UnderPresenter::attach(new TreeProbeContainer());
		$first = $container->getComponent('child');
		$second = $container['child'];

		self::assertSame($first, $second);
		self::assertSame(['child'], $container->created);
		// @phpstan-ignore orisai.nette.component.constantExistenceCheck
		self::assertTrue(isset($container['child']));
	}

	public function testOffsetExistsRunsTheFactory(): void
	{
		$container = UnderPresenter::attach(new TreeProbeContainer());

		// @phpstan-ignore orisai.nette.component.constantExistenceCheck
		self::assertTrue(isset($container['child']));
		self::assertSame(['child'], $container->created);
	}

	public function testAHeldNameRunsNoFactory(): void
	{
		$container = UnderPresenter::attach(new TreeProbeContainer());
		$added = new TreeProbeChild();
		$container->addComponent($added, 'child');

		self::assertSame($added, $container['child']);
		self::assertSame([], $container->created);
	}

	public function testOffsetSetAddsTheComponent(): void
	{
		$container = UnderPresenter::attach(new TreeProbeContainer());
		$added = new TreeProbeChild();
		$container['child'] = $added;

		self::assertSame($added, $container->getComponent('child'));
		self::assertSame([], $container->created);
	}

	public function testANameWithNoFactoryThrowsOrIsNullWithoutThrow(): void
	{
		$container = new TreeProbeContainer();

		self::assertNull($container->getComponent('missing', false));
		// @phpstan-ignore orisai.nette.component.constantExistenceCheck
		self::assertFalse(isset($container['missing']));

		$this->expectException(InvalidArgumentException::class);
		// @phpstan-ignore orisai.nette.component.noSuchComponent
		$container->getComponent('missing');
	}

	public function testAFactoryReturningNothingThatAddsNothingFails(): void
	{
		$container = UnderPresenter::attach(new TreeProbeContainer());

		try {
			$container->getComponent('nothing');
			self::fail('The read was expected to fail.');
		} catch (Throwable $e) {
			self::assertInstanceOf(UnexpectedValueException::class, $e);
			self::assertSame(['nothing'], $container->created);
		}
	}

	/** Without $throw too: a name with a factory is never null, which getComponent('x', false) is typed by. */
	public function testAFactoryReturningNothingThatAddsNothingFailsWithoutThrowToo(): void
	{
		$container = UnderPresenter::attach(new TreeProbeContainer());

		try {
			$container->getComponent('nothing', false);
			self::fail('The read was expected to fail.');
		} catch (Throwable $e) {
			self::assertInstanceOf(UnexpectedValueException::class, $e);
		}
	}

	public function testRemovingTheChildRunsTheFactoryAgain(): void
	{
		$container = UnderPresenter::attach(new TreeProbeContainer());
		$first = $container['child'];
		$container->removeComponent($first);
		$second = $container['child'];

		self::assertNotSame($first, $second);
		self::assertSame(['child', 'child'], $container->created);
	}

	public function testOffsetUnsetRemovesTheChild(): void
	{
		$container = UnderPresenter::attach(new TreeProbeContainer());
		$first = $container['child'];
		unset($container['child']);

		self::assertNotSame($first, $container['child']);
		self::assertSame(['child', 'child'], $container->created);
	}

	// offsetUnset() reads the name lazily first: an unheld name with a factory runs it, and the created child is
	// removed at once, so the next read runs the factory again.
	public function testUnsettingANameTheContainerDoesNotHoldRunsItsFactoryAndRemovesTheChild(): void
	{
		$container = UnderPresenter::attach(new TreeProbeContainer());
		unset($container['child']);

		self::assertSame(['child'], $container->created);
		$container->getComponent('child');
		self::assertSame(['child', 'child'], $container->created);
	}

	// removeComponent() and offsetUnset() set the removed child's parent to null, so a lookup through it throws, and the
	// child's monitors see it detached.
	public function testRemovingOrUnsettingAChildDetachesIt(): void
	{
		$container = UnderPresenter::attach(new TreeProbeContainer());
		$removed = $container['child'];
		$detached = [];
		$removed->monitor(TreeProbeContainer::class, null, static function () use (&$detached): void {
			$detached[] = 'removed';
		});
		$container->removeComponent($removed);
		self::assertNull($removed->getParent());
		self::assertSame(['removed'], $detached);

		$unset = new TreeProbeChild();
		$container['other'] = $unset;
		unset($container['other']);
		self::assertNull($unset->getParent());

		$this->expectException(InvalidStateException::class);
		// @phpstan-ignore orisai.nette.component.unattachedParentAccess
		$unset->lookup(TreeProbeContainer::class);
	}

	// getComponents() without arguments gives the children the container holds now: a removed one is gone, a name
	// with a factory nothing read yet is not there.
	public function testIteratingTheChildrenYieldsTheHeldOnes(): void
	{
		$container = new TreeProbeContainer();
		$kept = new TreeProbeChild();
		$container['kept'] = $kept;
		$container['removed'] = new TreeProbeChild();
		unset($container['removed']);

		$iterated = [];
		foreach ($container->getComponents() as $name => $component) {
			$iterated[$name] = $component;
		}

		self::assertSame(['kept' => $kept], $iterated);

		$iterated = [];
		foreach ($container->getComponents(false) as $name => $component) {
			$iterated[$name] = $component;
		}

		self::assertSame(['kept' => $kept], $iterated);
	}

	// The factory of a name is createComponent<ucfirst(name)>(), and only for a name ucfirst() changes: a capitalised name
	// finds none although PHP's method names ignore case; a digit-only name has none either but can be added.
	public function testTheFactoryOfANameIsItsUcfirst(): void
	{
		$container = UnderPresenter::attach(new TreeProbeContainer());
		self::assertNull($container->getComponent('Child', false));
		self::assertNull($container->getComponent('0', false));
		self::assertSame([], $container->created);

		$zero = new TreeProbeChild();
		$container->addComponent($zero, '0');
		self::assertSame($zero, $container['0']);

		$this->expectException(InvalidArgumentException::class);
		// @phpstan-ignore orisai.nette.component.possiblyNoSuchComponent (what the test pins)
		$container->getComponent('Child');
	}

	/** A joined name reads hop by hop: the first segment runs its factory, the rest is read on the child. */
	public function testAJoinedNameReadsHopByHop(): void
	{
		$container = UnderPresenter::attach(new TreeProbeContainer());
		self::assertNull($container->getComponent('child-missing', false));
		self::assertSame(['child'], $container->created);

		$this->expectException(InvalidArgumentException::class);
		// @phpstan-ignore orisai.nette.component.possiblyNoSuchComponent
		$container->getComponent('child-missing');
	}

	/** A container without the ArrayAccess trait reads through getComponent() alone, with the same lazy read. */
	public function testAPlainContainerReadsThroughGetComponent(): void
	{
		$container = new Container();
		self::assertNull($container->getComponent('missing', false));

		$this->expectException(InvalidArgumentException::class);
		// @phpstan-ignore orisai.nette.component.noSuchComponent
		$container->getComponent('missing');
	}

	public function testAnOverridingCreateComponentDecidesWhatANameCreates(): void
	{
		$names = [];
		$multiplier = new Multiplier(static function (string $name) use (&$names): Container {
			$names[] = $name;

			return new TreeProbeChild();
		});

		$first = $multiplier['7'];
		self::assertSame(TreeProbeChild::class, get_class($first));
		self::assertSame($first, $multiplier->getComponent('7', false));
		self::assertSame(['7'], $names);
	}

	// A direct call of a factory runs its body and attaches nothing: the container does not hold the child, the next read
	// runs the factory again and holds another object, and the first one has no parent.
	public function testADirectCallOfAFactoryAttachesNothing(): void
	{
		$container = UnderPresenter::attach(new TreeDirectFactoryContainer());
		$direct = $container->createDirectly();

		self::assertSame(['child'], $container->created);
		self::assertNull($direct->getParent());
		$read = $container['child'];
		self::assertSame(['child', 'child'], $container->created);
		self::assertNotSame($direct, $read);
		self::assertSame($container, $read->getParent());
		self::assertNull($direct->getParent());
	}

	public function testAFactoryResultAddedExplicitlyIsHeld(): void
	{
		$assigned = new TreeDirectFactoryContainer();
		$child = $assigned->assignCreated();
		self::assertSame($child, $assigned['child']);
		self::assertSame($assigned, $child->getParent());
		self::assertSame(['child'], $assigned->created);

		$added = new TreeDirectFactoryContainer();
		$child = $added->addCreated();
		self::assertSame($child, $added['child']);
		self::assertSame($added, $child->getParent());
		self::assertSame(['child'], $added->created);
	}

	public function testAddingUnderAHeldNameFails(): void
	{
		$container = UnderPresenter::attach(new TreeProbeContainer());
		$container->getComponent('child');

		$this->expectException(InvalidStateException::class);
		$container->addComponent(new TreeProbeChild(), 'child');
	}

}
