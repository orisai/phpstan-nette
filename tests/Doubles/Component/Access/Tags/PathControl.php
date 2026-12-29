<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\Tags;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

/**
 * @orisai-nette-component-scope parent write form
 * @orisai-nette-component-scope parent write from
 * @orisai-nette-component-scope parent write form-email
 * @orisai-nette-component-scope parent write form-emial
 * @orisai-nette-component-scope parent write later
 * @orisai-nette-component-scope parent add|read missing
 * @orisai-nette-component-scope parent read
 */
final class PathControl extends Control
{

	public function render(): void
	{
		$this['later'] = new Form();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('email');

		return $form;
	}

}
