<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\RendererClosed;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Rendering\DefaultFormRenderer;
use function PHPStan\dumpType;

class RendererClosedBootstrap extends DefaultFormRenderer
{

}

final class RendererClosedOverridingForm extends Form
{

	public function getRenderer(): RendererClosedBootstrap
	{
		return new RendererClosedBootstrap();
	}

}

abstract class RendererClosedSameBase extends Control
{

	public function read(): void
	{
		dumpType($this['form']->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\RendererClosed\RendererClosedBootstrap
	}

	abstract protected function createComponentForm(): Form;

}

final class RendererClosedSameFirst extends RendererClosedSameBase
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->setRenderer(new RendererClosedBootstrap());

		return $form;
	}

}

final class RendererClosedSameSecond extends RendererClosedSameBase
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');
		$form->setRenderer(new RendererClosedBootstrap());

		return $form;
	}

}

abstract class RendererClosedMixedBase extends Control
{

	public function read(): void
	{
		dumpType($this['form']->getRenderer()); // => Nette\Forms\FormRenderer
	}

	abstract protected function createComponentForm(): Form;

}

final class RendererClosedMixedPlain extends RendererClosedMixedBase
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->setRenderer(new RendererClosedBootstrap());

		return $form;
	}

}

final class RendererClosedMixedOverriding extends RendererClosedMixedBase
{

	protected function createComponentForm(): Form
	{
		return new RendererClosedOverridingForm();
	}

}
