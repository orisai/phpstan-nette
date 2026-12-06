<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component;

use Kdyby\Replicator\Container as Replicator;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;
use Nette\Application\UI\Presenter;
use Nette\ComponentModel\Component;
use Nette\Forms\Container;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Form;
use Nette\InvalidStateException;
use Nette\NotImplementedException;
use Nette\UnexpectedValueException;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\CloneTyped\ConstructingFinal;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\CloneTyped\SkippingConstructor;
use Throwable;
use function get_class;

// The trace keeps no tree of a clone of a forms container because nette/forms' Container::__clone() throws on every
// supported line: should a release implement it, the clone's children are to be modelled (follow-ups.md). A
// component-model container clones its children, attached to the copy, and the copy leaves its parent. A control of a
// form (no container) is cloned detached by Component::__clone() and throws nothing, the original staying attached.
final class FormCloneVendorTest extends BaseTestCase
{

	/**
	 * @return iterable<string, array{callable(): object}>
	 */
	public static function provideFormsContainers(): iterable
	{
		yield 'form' => [static function (): object {
			$form = new Form();
			$form->addText('a');

			return $form;
		}];

		yield 'application form' => [static fn (): object => new UiForm()];

		yield 'empty container' => [static fn (): object => new Container()];

		yield 'container of a form' => [static function (): object {
			$form = new Form();

			return $form->addContainer('c');
		}];

		yield 'replicator' => [static fn (): object => new Replicator(static function (): void {
		})];

		yield 'control holding a form' => [static function (): object {
			$control = new class extends Control {

			};
			$control->addComponent(new UiForm(), 'form');

			return $control;
		}];
	}

	/**
	 * @param callable(): object $create
	 *
	 * @dataProvider provideFormsContainers
	 */
	public function testACloneOfAFormsContainerThrows(callable $create): void
	{
		$object = $create();
		$this->expectException(NotImplementedException::class);
		$this->expectExceptionMessage('Form cloning is not supported yet.');

		// @phpstan-ignore expr.resultUnused
		clone $object;
	}

	/**
	 * @return iterable<string, array{callable(Container): BaseControl}>
	 */
	public static function provideControls(): iterable
	{
		yield 'text' => [static fn (Container $c): BaseControl => $c->addText('a')];
		yield 'text area' => [static fn (Container $c): BaseControl => $c->addTextArea('a')];
		yield 'password' => [static fn (Container $c): BaseControl => $c->addPassword('a')];
		yield 'email' => [static fn (Container $c): BaseControl => $c->addEmail('a')];
		yield 'integer' => [static fn (Container $c): BaseControl => $c->addInteger('a')];
		yield 'upload' => [static fn (Container $c): BaseControl => $c->addUpload('a')];
		yield 'multi upload' => [static fn (Container $c): BaseControl => $c->addMultiUpload('a')];
		yield 'hidden' => [static fn (Container $c): BaseControl => $c->addHidden('a')];
		yield 'checkbox' => [static fn (Container $c): BaseControl => $c->addCheckbox('a')];
		yield 'radio list' => [static fn (Container $c): BaseControl => $c->addRadioList('a', null, ['x' => 'X'])];
		yield 'checkbox list' => [static fn (Container $c): BaseControl => $c->addCheckboxList(
			'a',
			null,
			['x' => 'X'],
		)];

		yield 'select' => [static fn (Container $c): BaseControl => $c->addSelect('a', null, ['x' => 'X'])];
		yield 'multi select' => [static fn (Container $c): BaseControl => $c->addMultiSelect('a', null, ['x' => 'X'])];
		yield 'submit' => [static fn (Container $c): BaseControl => $c->addSubmit('a')];
		yield 'button' => [static fn (Container $c): BaseControl => $c->addButton('a')];
		yield 'image button' => [static fn (Container $c): BaseControl => $c->addImageButton('a')];
	}

	/**
	 * @param callable(Container): BaseControl $add
	 *
	 * @dataProvider provideControls
	 */
	public function testAControlAttachedToAFormIsClonedDetached(callable $add): void
	{
		foreach ([false, true] as $nested) {
			$form = new UiForm();
			$parent = $nested ? $form->addContainer('box') : $form;
			$control = $add($parent);
			$control->addRule(Form::Filled);
			$copy = clone $control;

			self::assertNull($copy->getParent());
			self::assertNull($copy->getForm(false));
			self::assertNull($copy->lookup(Form::class, false));
			self::assertSame($parent, $control->getParent());
			self::assertSame($form, $control->getForm());
			self::assertSame($control, $parent->getComponent('a', false));
		}
	}

	public function testAControlCloneCompletesDetached(): void
	{
		$form = new Form();
		$input = $form->addText('a');
		$input->setDefaultValue('v');
		$copy = clone $input;

		self::assertNull($copy->getParent());
		self::assertNull($copy->getForm(false));
		self::assertSame('v', $copy->getValue());
		self::assertSame($input->getRules(), $copy->getRules());
	}

	public function testAComponentModelContainerClonesItsChildrenIntoTheCopy(): void
	{
		$parent = new class extends Control {

		};
		$control = new class extends Control {

		};
		$child = new class extends Control {

		};
		$parent->addComponent($control, 'control');
		$control->addComponent($child, 'child');
		$copy = clone $control;

		$copied = [];
		foreach ($copy->getComponents() as $component) {
			$copied[] = $component;
		}

		self::assertNull($copy->getParent());
		self::assertCount(1, $copied);
		self::assertNotSame($child, $copied[0]);
		self::assertSame($copy, $copied[0]->getParent());
		self::assertSame($control, $child->getParent());
	}

	// A control throws only while a forms container is attached to it, directly or under a child: before its factory
	// ran, and once the form is removed, its clone completes (FormCloneRule's proofs, design-rulings.md).
	public function testAControlThrowsOnlyWhileAFormIsAttachedToIt(): void
	{
		$create = static fn (): Control => new class extends Control {

			protected function createComponentForm(): UiForm
			{
				return new UiForm();
			}

		};

		$control = $create();
		// @phpstan-ignore orisai.nette.forms.possiblyCloneNotSupported (the factory has not run, the clone completes)
		$copy = clone $control;
		self::assertCount(0, self::children($copy));

		$form = $control['form'];
		self::assertSame($form, $control->getComponent('form'));
		self::assertCloneThrows($control);

		$fetched = $create();
		$fetched->getComponent('form');
		self::assertCloneThrows($fetched);

		$assigned = $create();
		$assigned['other'] = new UiForm();
		self::assertCloneThrows($assigned);

		$control->removeComponent($control->getComponent('form'));
		// @phpstan-ignore orisai.nette.forms.possiblyCloneNotSupported (the form is removed, the clone completes)
		self::assertCount(0, self::children(clone $control));

		$parent = $create();
		$parent->addComponent($assigned, 'child');
		self::assertCloneThrows($parent);
	}

	// A form under a child is cloned only through children keeping the component model's deep clone: a child whose
	// __clone() does not call its parent's keeps its children, the form among them, uncloned (FormCloneRule's proof
	// through children, design-rulings.md).
	public function testAFormUnderAChildIsClonedThroughChildrenKeepingTheDeepClone(): void
	{
		$deep = new class extends Control {

			public function __clone()
			{
				parent::__clone();
			}

		};
		$deep->addComponent(new UiForm(), 'form');
		$parent = new class extends Control {

		};
		$parent->addComponent($deep, 'child');
		self::assertCloneThrows($parent);

		$shallow = new class extends Control {

			public function __clone()
			{
				// the children stay the original's
			}

		};
		$form = new UiForm();
		$shallow->addComponent($form, 'form');
		$holder = new class extends Control {

		};
		$holder->addComponent($shallow, 'child');
		$copy = clone $holder;
		$copied = self::children($copy)[0];
		self::assertNotSame($shallow, $copied);
		self::assertInstanceOf(Control::class, $copied);
		self::assertSame([$form], self::children($copied));
		self::assertSame($shallow, $form->getParent());
	}

	// What each guard nette offers proves of a form attached at a clone (FormCloneRule's guards, design-rulings.md): isset()
	// and getComponent(…, false) run the factory, which attaches the form whatever the outcome, and a factory returning
	// none throws from both; getParent() names the one container the clone of which copies the form; lookup() names an
	// ancestor, whose clone copies the form only through children keeping the deep clone.
	public function testWhatEachGuardProves(): void
	{
		$create = static fn (?UiForm $form): Control => new class ($form) extends Control {

			private ?UiForm $form;

			public function __construct(?UiForm $form)
			{
				$this->form = $form;
			}

			protected function createComponentForm(): ?UiForm
			{
				return $this->form;
			}

		};

		$checked = $create(new UiForm());
		// @phpstan-ignore orisai.nette.component.constantExistenceCheck (the factory runs, what the test pins)
		self::assertTrue(isset($checked['form']));
		self::assertCloneThrows($checked);

		$nullable = $create(new UiForm());
		self::assertNotNull($nullable->getComponent('form', false));
		self::assertCloneThrows($nullable);

		foreach ([
			// @phpstan-ignore orisai.nette.component.constantExistenceCheck (the factory returns none, what the test pins)
			static fn (Control $c): bool => isset($c['form']),
			// @phpstan-ignore notIdentical.alwaysTrue (the factory returns none, what the test pins)
			static fn (Control $c): bool => $c->getComponent('form', false) !== null,
		] as $guard) {
			try {
				$guard($create(null));
				self::fail('The guard completed.');
			} catch (UnexpectedValueException $e) {
				self::assertStringContainsString('did not return or create the desired component', $e->getMessage());
			}
		}

		$form = new UiForm();
		$parent = $create(null);
		$parent->addComponent($form, 'other');
		self::assertSame($parent, $form->getParent());
		self::assertCloneThrows($parent);

		$shallow = new class extends Control {

			public function __clone()
			{
				// the children stay the original's
			}

		};
		$deep = new UiForm();
		$shallow->addComponent($deep, 'form');
		$ancestor = $create(null);
		$ancestor->addComponent($shallow, 'child');
		$closest = $deep->lookup(Control::class, false);
		self::assertNotNull($closest);
		self::assertSame($ancestor, $closest->getParent());
		self::assertSame($ancestor, $deep->lookup(get_class($ancestor), false));
		// @phpstan-ignore orisai.nette.forms.possiblyCloneNotSupported (the child keeps the form uncloned)
		self::assertCount(1, self::children(clone $ancestor));
	}

	// A constructor attaching a form makes the clone of the object it created throw, nette/application's form attaching
	// itself to the parent it is given among them; a clone in the constructor before the add completes, so a clone of
	// `$this` is not proven by the class's constructor (FormCloneRule's constructor proof, design-rulings.md).
	public function testAConstructorAttachingAFormProvesTheCloneOfTheObjectItCreated(): void
	{
		$built = new class extends Control {

		};
		new UiForm($built, 'form');
		self::assertCloneThrows($built);

		$constructing = new class extends Control {

			/** @var list<Control> */
			public array $copies = [];

			public function __construct(bool $copyFirst = false)
			{
				if ($copyFirst) {
					$this->copies[] = clone $this;
				}

				$this->addComponent(new UiForm(), 'form');
			}

		};
		self::assertCloneThrows($constructing);

		$copyingFirst = new $constructing(true);
		self::assertCount(1, $copyingFirst->copies);
		self::assertCount(0, self::children($copyingFirst->copies[0]));
	}

	// The constructor of a final class attaching a form makes the clone of every object of it throw (FormCloneRule's proof
	// for a value of the class); code outside the class removing the form lets the clone complete, which the removals
	// collected over the analysed files find (design-rulings.md, 2026-12-06: the full proof), and a subclass of a class
	// that is not final may skip the constructor attaching it.
	public function testTheConstructorOfAFinalClassProvesTheCloneOfEveryObjectOfIt(): void
	{
		self::assertCloneThrows(new ConstructingFinal());

		$removed = new ConstructingFinal();
		$removed->removeComponent($removed->getComponent('form'));
		// @phpstan-ignore orisai.nette.forms.possiblyCloneNotSupported (removed outside the class, the line above: the clone completes)
		$copy = clone $removed;
		self::assertCount(0, self::children($copy));

		$skipping = new SkippingConstructor();
		$copy = clone $skipping;
		self::assertCount(0, self::children($copy));
	}

	// What each operation the removal collector keeps does to a form attached by a final class's constructor
	// (ComponentRemovalCollector): removeComponent(), unset() and offsetUnset() on the holder, and a removal of the form
	// from a child between or of that child, detach it and the clone completes; setParent(null) on the form leaves it
	// among the holder's children with no parent, after which the clone no longer throws NotImplementedException (an
	// assertion or an error of the component model instead), so it is kept too. setParent() with a parent on an attached
	// form throws and detaches nothing, so it is not kept.
	public function testEveryKeptRemovalChangesTheCloneOfAFormAttachedByAConstructor(): void
	{
		$removed = new ConstructingFinal();
		$removed->removeComponent($removed->getComponent('form'));
		self::assertCloneCompletes($removed);

		$unset = new ConstructingFinal();
		unset($unset['form']);
		self::assertCloneCompletes($unset);

		$offsetUnset = new ConstructingFinal();
		$offsetUnset->offsetUnset('form');
		self::assertCloneCompletes($offsetUnset);

		$detached = new ConstructingFinal();
		$form = $detached->getComponent('form');
		self::assertInstanceOf(UiForm::class, $form);
		$form->setParent(null); // @phpstan-ignore method.internal (what the test pins)
		self::assertCount(1, self::children($detached));
		self::assertCloneDoesNotThrowNotImplemented($detached);

		$given = new ConstructingFinal();
		$attached = $given->getComponent('form');
		self::assertInstanceOf(UiForm::class, $attached);
		$other = new class extends Control {

		};
		try {
			$attached->setParent($other, 'form'); // @phpstan-ignore method.internal (what the test pins)
			self::fail('setParent() with a parent completed.');
		} catch (InvalidStateException $e) {
			self::assertSame($given, $attached->getParent());
		}

		self::assertCloneThrows($given);

		$between = static function (): Control {
			$grid = new class extends Control {

			};
			$grid->addComponent(new UiForm(), 'form');
			$holder = new class extends Control {

			};
			$holder->addComponent($grid, 'grid');

			return $holder;
		};
		$fromChild = $between();
		self::assertCloneThrows($fromChild);
		// @phpstan-ignore orisai.nette.component.possiblyNoSuchComponent (added by the closure)
		$grid = $fromChild->getComponent('grid');
		self::assertInstanceOf(Control::class, $grid);
		$grid->removeComponent($grid->getComponent('form'));
		self::assertCloneCompletes($fromChild);

		$child = $between();
		$child->removeComponent($child->getComponent('grid'));
		self::assertCloneCompletes($child);
	}

	// A monitor() callback of a form runs with the form attached under the ancestor it receives, whether registered before
	// the attach or after (then at once): a clone of that ancestor reaches the form through children keeping the deep
	// clone and throws, out of the attach or of monitor(); a child between whose __clone() does not call its parent's
	// keeps the form uncloned, as a grid between a presenter and its form does. The deprecated attached() method is no
	// callback on nette/component-model 4.
	public function testAMonitorCallbackOfAFormReceivesAnAncestorItIsAttachedUnder(): void
	{
		$clones = static function (Control $ancestor): void {
			$copy = clone $ancestor;
			self::assertNotSame($ancestor, $copy);
		};

		$form = new UiForm();
		$form->monitor(Control::class, $clones);
		$parent = new class extends Control {

		};
		self::assertCloneThrowsFrom(static fn () => $parent->addComponent($form, 'form'));

		$attached = new UiForm();
		$holder = new class extends Control {

		};
		$holder->addComponent($attached, 'form');
		self::assertCloneThrowsFrom(static fn () => $attached->monitor(Control::class, $clones));

		$shallow = new class extends Control {

			public function __clone()
			{
				// the children stay the original's
			}

		};
		$deep = new UiForm();
		$shallow->addComponent($deep, 'form');
		$ancestor = new class extends Control {

		};
		$ancestor->addComponent($shallow, 'child');
		$received = [];
		$deep->monitor(get_class($ancestor), static function (Control $control) use (&$received): void {
			$received[] = $control;
			$copy = clone $control;
			self::assertCount(1, self::children($copy));
		});
		self::assertSame([$ancestor], $received);

		$grid = new class extends Control {

			public function __clone()
			{
				// the children stay the original's
			}

		};
		$gridForm = new UiForm();
		$grid->addComponent($gridForm, 'form');
		$presenter = new class extends Presenter {

		};
		$copies = [];
		$gridForm->monitor(Presenter::class, static function (Presenter $monitored) use (&$copies): void {
			$copies[] = clone $monitored;
		});
		$presenter->addComponent($grid, 'grid');
		self::assertCount(1, $copies);
		$copiedGrid = self::children($copies[0])[0];
		self::assertInstanceOf(Control::class, $copiedGrid);
		self::assertNotSame($grid, $copiedGrid);
		self::assertSame([$gridForm], self::children($copiedGrid));

		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/component-model', '<4'),
			(new ReflectionClass(Component::class))->hasMethod('attached'),
		);
	}

	/**
	 * @param callable(): mixed $attach
	 */
	private static function assertCloneThrowsFrom(callable $attach): void
	{
		try {
			$attach();
			self::fail('The callback completed.');
		} catch (NotImplementedException $e) {
			self::assertSame('Form cloning is not supported yet.', $e->getMessage());
		}
	}

	private static function assertCloneCompletes(Control $control): void
	{
		$copy = clone $control;
		self::assertNotSame($control, $copy);
	}

	private static function assertCloneDoesNotThrowNotImplemented(Control $control): void
	{
		$thrown = null;
		try {
			$copy = clone $control;
			self::assertNotSame($control, $copy);
		} catch (Throwable $e) {
			$thrown = $e;
		}

		self::assertNotInstanceOf(NotImplementedException::class, $thrown);
	}

	private static function assertCloneThrows(Control $control): void
	{
		try {
			// @phpstan-ignore expr.resultUnused (what the test pins)
			clone $control;
			self::fail('The clone completed.');
		} catch (NotImplementedException $e) { // @phpstan-ignore catch.neverThrown (PHPStan does not know a clone of a form throws, follow-ups.md)
			self::assertSame('Form cloning is not supported yet.', $e->getMessage());
		}
	}

	/**
	 * @return list<object>
	 */
	private static function children(Control $control): array
	{
		$children = [];
		foreach ($control->getComponents() as $component) {
			$children[] = $component;
		}

		return $children;
	}

}
