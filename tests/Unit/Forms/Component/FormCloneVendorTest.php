<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component;

use Kdyby\Replicator\Container as Replicator;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;
use Nette\Forms\Container;
use Nette\Forms\Form;
use Nette\NotImplementedException;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

// The trace keeps no tree of a clone of a forms container because nette/forms' Container::__clone() throws on every
// supported line: should a release implement it, the clone's children are to be modelled (follow-ups.md). A
// component-model container clones its children, attached to the copy, and the copy leaves its parent.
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

}
