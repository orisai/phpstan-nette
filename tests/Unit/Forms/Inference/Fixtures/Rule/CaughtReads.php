<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\InvalidArgumentException;
use RuntimeException;
use Throwable;

// A read inside a try catching what a missing component throws is guarded where the component may exist: a name held
// on some paths only and a name an open shape does not know. A name a closed shape lacks stays certain, and a catch of
// another class, a read in the catch and a read in a closure created inside the try are not guarded.
final class CaughtReads extends Control
{

	public bool $flag = false;

	/** @var list<string> */
	public array $names = [];

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('q');
		if ($this->flag) {
			$form->addText('sometimes');
		}

		try {
			$form['sometimes']->getValue();
			$form->getComponent('sometimes')->getValue();
		} catch (InvalidArgumentException $e) {
		}

		try {
			$form['sometimes']->getValue();
		} catch (RuntimeException $e) {
			$form['sometimes']->getValue();
		}

		try {
			$form['nope']->getValue();
		} catch (Throwable $e) {
		}

		try {
			$read = static fn () => $form['sometimes'];
		} catch (Throwable $e) {
		}

		return $form;
	}

	protected function createComponentOpen(): Form
	{
		$form = new Form();
		foreach ($this->names as $name) {
			$form->addText($name);
		}

		try {
			$form['any']->getValue();
		} catch (Throwable $e) {
		}

		$form['any']->getValue();

		return $form;
	}

}
