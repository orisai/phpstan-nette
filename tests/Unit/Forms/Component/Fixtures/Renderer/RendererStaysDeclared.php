<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\FormRenderer;
use function PHPStan\dumpType;

interface RendererStaysDeclaredConfigurator
{

	public function configure(Form $form): void;

}

abstract class RendererStaysDeclaredBase extends Control
{

	public function read(): void
	{
		dumpType($this['form']->getRenderer()); // => Nette\Forms\FormRenderer
	}

	abstract protected function createComponentForm(): Form;

}

final class RendererStaysDeclaredChild extends RendererStaysDeclaredBase
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->setRenderer(new RendererBootstrap());

		return $form;
	}

}

final class RendererStaysDeclared extends Control
{

	private RendererStaysDeclaredConfigurator $configurator;

	public function __construct(RendererStaysDeclaredConfigurator $configurator)
	{
		$this->configurator = $configurator;
	}

	/**
	 * @param mixed $anything
	 */
	public function locals(FormRenderer $given, $anything, Form $parameter): void
	{
		$interface = new Form();
		$interface->addText('x');
		$interface->setRenderer($given);
		dumpType($interface->getRenderer()); // => Nette\Forms\FormRenderer
		$interface->getRenderer()->renderPair($interface['x']); // !! Call to an undefined method Nette\Forms\FormRenderer::renderPair().

		$mixed = new Form();
		$mixed->setRenderer($anything);
		dumpType($mixed->getRenderer()); // => Nette\Forms\FormRenderer

		$handed = new Form();
		$handed->setRenderer(new RendererBootstrap());
		$this->configurator->configure($handed);
		dumpType($handed->getRenderer()); // => Nette\Forms\FormRenderer

		dumpType($parameter->getRenderer()); // => Nette\Forms\FormRenderer
		dumpType($this['unread']->getRenderer()); // => Nette\Forms\FormRenderer
	}

	protected function createComponentUnread(): Form
	{
		$form = new Form();
		$this->configurator->configure($form);

		return $form;
	}

}
