<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\FormsPrecision;

use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Form;

final class GetFormHop
{

	public function control(): void
	{
		$form = new GetFormHopForm();
		$form->addText('a');
		$form['nope'];
	}

	public function controlHandle(): void
	{
		$form = new GetFormHopForm();
		$form->addText('a');
		$probe = $form['a'];
		$probe->getForm()->addText('late');
		$form['late'];
		$form['nope'];
	}

	public function chainedOntoTheAdd(): void
	{
		$form = new GetFormHopForm();
		$form->addText('a')->getForm()->addText('late');
		$form['late'];
		$form['nope'];
	}

	public function buttonHandle(): void
	{
		$form = new GetFormHopForm();
		$button = $form->addSubmit('send');
		$button->getForm()->addText('late');
		$form['late'];
		$form['nope'];
	}

	public function parentHop(): void
	{
		$form = new GetFormHopForm();
		$form->addText('a');
		$form['a']->getParent()->addText('late');
		$form['late'];
		$form['nope'];
	}

	public function handedChild(): void
	{
		$form = new GetFormHopForm();
		$form->addText('a');
		$this->addThrough($form['a']);
		$form['late'];
		$form['nope'];
	}

	public function lookupOfAClass(): void
	{
		$form = new GetFormHopForm();
		$form->addText('a');
		$form['a']->lookup(Form::class)->addText('late');
		$form['late'];
		$form['nope'];
	}

	/**
	 * @param class-string<Form> $type
	 */
	public function lookupOfAnUnreadClass(string $type): void
	{
		$form = new GetFormHopForm();
		$form->addText('a');
		$form['a']->lookup($type)->addText('late');
		$form['late'];
	}

	public function aChildAddedOnSomePaths(bool $flag): void
	{
		$form = new GetFormHopForm();
		if ($flag) {
			$form->addText('a');
		}

		$form->getComponent('a')->getParent()->addText('late');
		$form['late'];
		$form['nope'];
	}

	public function aContainerChild(): void
	{
		$form = new GetFormHopForm();
		$box = $form->addContainer('box');
		$box->addText('a');
		$box['a']->getForm()->addText('late');
		$box['a']->getParent()->addText('inBox');
		$form['late'];
		$form['box']['inBox'];
		$form['inBox'];
	}

	private function addThrough(BaseControl $control): void
	{
		$control->getForm()->addText('late');
	}

}
