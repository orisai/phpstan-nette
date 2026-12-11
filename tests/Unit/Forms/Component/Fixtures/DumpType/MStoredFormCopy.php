<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

final class MStoredFormCopy extends Control
{

	private static AppForm $kept;

	private AppForm $form;

	public function __construct()
	{
		$this->form = new AppForm();
	}

	public function throughArray(): void
	{
		$form = new AppForm();
		$forms = ['first' => $form];
		$form->addText('name');
		dumpType($forms['first']['name']); // => Nette\ComponentModel\IComponent
	}

	public function throughStaticProperty(): void
	{
		$form = new AppForm();
		self::$kept = $form;
		$form->addText('name');
		dumpType(self::$kept['name']); // => Nette\ComponentModel\IComponent
		self::$kept->addText('mail');
		dumpType($form['mail']); // => Nette\ComponentModel\IComponent
	}

	public function propertyThenLocal(): void
	{
		$form = new AppForm();
		$this->form = $form;
		$form->addText('name');
		dumpType($this->form['name']); // => Nette\Forms\Controls\TextInput
	}

	public function localThenProperty(): void
	{
		$form = new AppForm();
		$this->form = $form;
		$this->form->addText('name');
		dumpType($form['name']); // => Nette\Forms\Controls\TextInput
	}

	public function local(): void
	{
		$form = new AppForm();
		$form->addText('name');
		$alias = $form;
		dumpType($alias['name']); // => Nette\Forms\Controls\TextInput
		dumpType($alias['nope']); // => *ERROR*
	}

}
