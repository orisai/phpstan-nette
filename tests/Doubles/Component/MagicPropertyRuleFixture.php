<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component;

use Nette\Application\UI\Control;
use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;

/**
 * SmartObject magic properties read their getter: `$presenter` runs getPresenter(), `$linkCurrent` isLinkCurrent(),
 * the `$form` of a form control or container getForm(), each throwing on a detached component.
 */
final class MagicPropertyRuleFixture extends Control
{

	private function detached(): void
	{
		$control = new self();
		$control->presenter;
		$control->linkCurrent;
		(new TextInput())->form;
		(new Container())->form;
	}

	private function attached(): void
	{
		$control = new self();
		$this['child'] = $control;
		$control->presenter;
	}

}
