<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\FormRenderer;
use function PHPStan\dumpType;

final class RendererSetInFactory extends Control
{

	public function local(bool $flag, FormRenderer $given): void
	{
		$none = new Form();
		dumpType($none->getRenderer()); // => Nette\Forms\Rendering\DefaultFormRenderer

		$set = new Form();
		$set->setRenderer(new RendererBootstrap());
		dumpType($set->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap
		$set->getRenderer()->renderCard();
		$set->getRenderer()->wrappers['controls']['container'] = null;

		$some = new Form();
		if ($flag) {
			$some->setRenderer(new RendererPlain());
		}

		dumpType($some->getRenderer()); // => Nette\Forms\Rendering\DefaultFormRenderer|Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererPlain

		$given2 = new Form();
		$given2->setRenderer($given);
		dumpType($given2->getRenderer()); // => Nette\Forms\FormRenderer
	}

	public function read(): void
	{
		dumpType($this['form']->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');
		$form->setRenderer(new RendererBootstrap());

		return $form;
	}

}
