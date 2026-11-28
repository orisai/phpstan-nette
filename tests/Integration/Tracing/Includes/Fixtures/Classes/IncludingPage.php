<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Tracing\Includes\Fixtures\Classes;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

final class IncludingPage extends Control
{

	public function local(): void
	{
		$form = new Form();
		$form->addText('email');
		include __DIR__ . '/../parts/banner.html'; // include-targets: ../parts/banner.html
		dumpType($form->getValues('array'));
		dumpType($form['nope']);
	}

	public function localThis(): void
	{
		$form = new Form();
		$form->addText('email');
		include __DIR__ . '/../parts/this-reader.php'; // include-targets: ../parts/this-reader.php
		dumpType($form->getValues('array'));
		dumpType($form['nope']);
	}

	public function localUnresolved(): void
	{
		$form = new Form();
		$form->addText('email');
		include __DIR__ . '/../parts/banner.html';
		dumpType($form->getValues('array'));
		dumpType($form['nope']);
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('email');
		include __DIR__ . '/../parts/banner.html'; // include-targets: ../parts/banner.html

		return $form;
	}

	protected function createComponentThisForm(): Form
	{
		$form = new Form();
		$form->addText('email');
		include __DIR__ . '/../parts/this-reader.php'; // include-targets: ../parts/this-reader.php

		return $form;
	}

	public function handleRead(): void
	{
		dumpType($this['form']->getValues('array'));
		dumpType($this['form']['nope']);
	}

	public function handleReadThis(): void
	{
		dumpType($this['thisForm']->getValues('array'));
		dumpType($this['thisForm']['nope']);
	}

}
