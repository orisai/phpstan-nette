<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Support\MNoLocalFormFactory;
use function PHPStan\dumpType;

// A handler of an abstract owner in an open project reads what the owner itself adds (design-rulings.md 2026-12-08).
abstract class MAbstractOwnerHandlerParam extends Control
{

	protected MNoLocalFormFactory $formFactory;

	public function __construct(MNoLocalFormFactory $formFactory)
	{
		$this->formFactory = $formFactory;
	}

	protected function createComponentForm(): Form
	{
		$form = $this->formFactory->createForm();
		$form->addHidden('id');
		$section = $form->addContainer('section');
		$this->section($section);
		$form->addSubmit('save', 'Save');
		$form->onValidate[] = [$this, 'validateForm'];

		return $form;
	}

	abstract protected function section(\Nette\Forms\Container $section): void;

	public function validateForm(Form $form): void
	{
		dumpType($form['id']); // => Nette\Forms\Controls\HiddenField
		dumpType($form['section']['a']); // => Nette\ComponentModel\IComponent
	}

}

final class MAbstractOwnerHandlerParamOne extends MAbstractOwnerHandlerParam
{

	protected function section(\Nette\Forms\Container $section): void
	{
		$section->addText('a');
	}

}
