<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Application\UI\Template;

class Builder
{

	public static function build(Form $form): void
	{
		AbsentHelper::add($form);
	}

	public static function buildByFunction(Form $form): void
	{
		absent_deep($form);
	}

	public static function buildByConstant(Form $form): void
	{
		$form->addText(AbsentDeepNames::Made);
	}

	public static function buildByGlobal(Form $form): void
	{
		$form->addText(ABSENT_DEEP_NAME);
	}

	public static function give(Template $template): void
	{
		AbsentGiver::give($template);
	}

	public static function attach(Control $x): void
	{
		AbsentAttacher::attach($x);
	}

}
