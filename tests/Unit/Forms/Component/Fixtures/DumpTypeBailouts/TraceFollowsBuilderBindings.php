<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Container;
use Nette\Forms\Controls\SelectBox;
use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

/** What the trace reads of a builder's bindings, conditions, closures and value inputs. */
final class TraceFollowsBuilderBindings extends Control
{

	public bool $flag = false;

	/** A modifier inside a conditional expression runs on some paths. */
	protected function createComponentCond(): Form
	{
		$form = new Form();
		$control = $form->addText('a');
		$this->flag && $control->setDisabled();
		$form->addText('b');
		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{a: string|null, b: string}
		$form2 = new Form();
		$control2 = $form2->addText('a');
		$this->flag ? $control2->setNullable() : null;
		dumpType($form2->getValues()); // => Nette\Utils\ArrayHash{a: string|null}

		return $form;
	}

	/** An add in a compound statement's header runs. */
	protected function createComponentHeader(): Form
	{
		$form = new Form();
		foreach ($form->addContainer('rows')->getComponents() as $c) {
		}

		if ($form->addText('x')->isRequired()) {
		}

		dumpType($form); // => Nette\Application\UI\Form{x: string, rows: Nette\Forms\Container{}}

		return $form;
	}

	/** A closure's by-value capture keeps the object it captured when the outer variable is rebound. */
	protected function createComponentCapture(): Form
	{
		$form = new Form();
		$box = $form->addContainer('box');
		$fill = function () use ($box): void {
			$box->addText('inner');
		};
		$box = $form->addContainer('other');
		$fill();
		dumpType($form); // => Nette\Application\UI\Form{box: Nette\Forms\Container{inner: string}, other: Nette\Forms\Container{}}

		return $form;
	}

	/** A by-value capture keeps its object when another closure rebinds the variable by reference later. */
	protected function createComponentByRef(): Form
	{
		$form = new Form();
		$box = $form->addContainer('box');
		$rebind = function () use (&$box, $form): void {
			$box = $form->addContainer('second');
		};
		$fill = function () use ($box): void {
			$box->addText('inner');
		};
		$rebind();
		$fill();
		dumpType($form); // => Nette\Application\UI\Form{box: Nette\Forms\Container{inner: string}, second: Nette\Forms\Container{}}

		return $form;
	}

	/** A variable captured by reference and rebound inside the closure holds the new object after the call. */
	protected function createComponentRebindInside(): Form
	{
		$form = new Form();
		$box = $form->addContainer('box');
		$go = function () use (&$box, $form): void {
			$box = $form->addContainer('second');
		};
		$go();
		$box->addText('inner');
		dumpType($form); // => Nette\Application\UI\Form{box: Nette\Forms\Container{}, second: Nette\Forms\Container{inner: string}}

		return $form;
	}

	/** A closure's parameter is another variable than the outer one of its name. */
	protected function createComponentShadow(): Form
	{
		$form = new Form();
		$box = $form->addContainer('box');
		$fill = function (Container $box): void {
			$box->addText('inner');
		};
		$fill($form->addContainer('other'));
		dumpType($form); // => Nette\Application\UI\Form{box: Nette\Forms\Container{}, other: Nette\Forms\Container{inner: string}}

		return $form;
	}

	/** A control assigned by offset or addComponent() is of its class; items held in a local are read by their type. */
	protected function createComponentInputs(): Form
	{
		$form = new Form();
		$control = new SelectBox();
		$form['x'] = $control;
		$other = new TextInput();
		$form->addComponent($other, 'y');
		$items = ['a' => 'A', 'b' => 'B'];
		$form->addSelect('s')->setItems($items);
		dumpType($form); // => Nette\Application\UI\Form{x: int|string|null, y: string+validated(string), s: 'a'|'b'|null}
		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{x: int|string|null, y: string, s: 'a'|'b'|null}

		return $form;
	}

}
