<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

final class MStoredFormCopy extends Control
{

	private static ApplicationForm $kept;

	private ApplicationForm $form;

	public function __construct()
	{
		$this->form = new ApplicationForm();
	}

	public function throughArray(): void
	{
		$form = new ApplicationForm();
		$forms = ['first' => $form];
		$form->addText('name');
		dumpType($forms['first']['name']); // => Nette\ComponentModel\IComponent
	}

	public function throughStaticProperty(): void
	{
		$form = new ApplicationForm();
		self::$kept = $form;
		$form->addText('name');
		dumpType(self::$kept['name']); // => Nette\ComponentModel\IComponent
		self::$kept->addText('mail');
		dumpType($form['mail']); // => Nette\ComponentModel\IComponent
	}

	public function propertyThenLocal(): void
	{
		$form = new ApplicationForm();
		$this->form = $form;
		$form->addText('name');
		dumpType($this->form['name']); // => Nette\Forms\Controls\TextInput
	}

	public function localThenProperty(): void
	{
		$form = new ApplicationForm();
		$this->form = $form;
		$this->form->addText('name');
		dumpType($form['name']); // => Nette\Forms\Controls\TextInput
	}

	public function local(): void
	{
		$form = new ApplicationForm();
		$form->addText('name');
		$alias = $form;
		dumpType($alias['name']); // => Nette\Forms\Controls\TextInput
		dumpType($alias['nope']); // => *ERROR*
	}

}
