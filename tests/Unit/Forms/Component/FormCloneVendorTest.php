<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component;

use Kdyby\Replicator\Container as Replicator;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;
use Nette\Forms\Container;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Form;
use Nette\NotImplementedException;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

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
