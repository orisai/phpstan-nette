<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Rendering\DefaultFormRenderer;
use function PHPStan\dumpType;

final class RendererWaysExtra1 extends DefaultFormRenderer
{

}

final class RendererWaysExtra2 extends DefaultFormRenderer
{

}

final class RendererWaysExtra3 extends DefaultFormRenderer
{

}

final class RendererWaysExtra4 extends DefaultFormRenderer
{

}

final class RendererWaysExtra5 extends DefaultFormRenderer
{

}

final class RendererWaysExtra6 extends DefaultFormRenderer
{

}

final class RendererWaysExtra7 extends DefaultFormRenderer
{

}

final class RendererWaysFactory
{

	public function create(): Form
	{
		$form = new Form();
		$form->setRenderer(new RendererBootstrap());

		return $form;
	}

	public function createPlain(): Form
	{
		return new Form();
	}

}

class RendererWaysSelfForm extends Form
{

	public function __construct()
	{
		parent::__construct();
		$this->setRenderer(new RendererBootstrap());
	}

}

final class RendererWays extends Control
{

	private RendererWaysFactory $factory;

	private RendererBootstrap $renderer;

	public function __construct(RendererWaysFactory $factory, RendererBootstrap $renderer)
	{
		$this->factory = $factory;
		$this->renderer = $renderer;
	}

	public function reads(): void
	{
		dumpType($this['service']->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap
		dumpType($this['after']->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererPlain
		dumpType($this['self']->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap
		dumpType($this['outside']->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap|Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererPlain
		dumpType($this['handed']->getRenderer()); // => Nette\Forms\FormRenderer
	}

	public function joined(bool $flag): void
	{
		$form = $flag ? $this['first'] : $this['second'];
		dumpType($form->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap|Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererPlain
	}

	public function handleSwitch(): void
	{
		$this['outside']->setRenderer(new RendererPlain());
	}

	/**
	 * @param list<string> $names
	 */
	public function locals(bool $flag, array $names): void
	{
		$early = new Form();
		dumpType($early->getRenderer()); // => Nette\Forms\Rendering\DefaultFormRenderer
		$early->setRenderer(new RendererPlain());

		$none = new Form();
		$none->setRenderer(null);
		dumpType($none->getRenderer()); // => Nette\Forms\Rendering\DefaultFormRenderer

		$fluent = (new Form())->setRenderer(new RendererPlain());
		dumpType($fluent->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererPlain

		$configured = new RendererBootstrap();
		$configured->wrappers['controls']['container'] = null;
		$held = new Form();
		$held->setRenderer($configured);
		dumpType($held->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap

		$typed = new Form();
		$typed->setRenderer($this->renderer);
		dumpType($typed->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap

		$either = new Form();
		if ($flag) {
			$either->setRenderer(new RendererBootstrap());
		} else {
			$either->setRenderer(new RendererPlain());
		}

		dumpType($either->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap|Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererPlain

		$replaced = new Form();
		$replaced->setRenderer(new RendererPlain());
		$replaced->setRenderer(new RendererBootstrap());
		dumpType($replaced->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap

		$dynamic = new Form();
		foreach ($names as $name) {
			$dynamic->addText($name);
		}

		$dynamic->setRenderer(new RendererPlain());
		dumpType($dynamic->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererPlain

		$first = new Form();
		$second = new Form();
		$one = $flag ? $first : $second;
		$one->setRenderer(new RendererPlain());
		dumpType($first->getRenderer()); // => Nette\Forms\Rendering\DefaultFormRenderer|Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererPlain

		$many = new Form();
		$either2 = $flag ? $many : new Form();
		$either2->setRenderer(new RendererBootstrap());
		$either2->setRenderer(new RendererPlain());
		$either2->setRenderer(new RendererWaysExtra1());
		$either2->setRenderer(new RendererWaysExtra2());
		$either2->setRenderer(new RendererWaysExtra3());
		$either2->setRenderer(new RendererWaysExtra4());
		$either2->setRenderer(new RendererWaysExtra5());
		$either2->setRenderer(new RendererWaysExtra6());
		$either2->setRenderer(new RendererWaysExtra7());
		dumpType($many->getRenderer()); // => Nette\Forms\FormRenderer

		$self = new RendererWaysSelfForm();
		dumpType($self->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap
	}

	protected function createComponentService(): Form
	{
		$form = $this->factory->create();
		$form->addText('name');
		$form->onSuccess[] = static function (Form $form): void {
			dumpType($form->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap
		};

		return $form;
	}

	protected function createComponentAfter(): Form
	{
		$form = $this->factory->createPlain();
		$form->setRenderer(new RendererPlain());

		return $form;
	}

	protected function createComponentFirst(): Form
	{
		$form = new Form();
		$form->setRenderer(new RendererBootstrap());

		return $form;
	}

	protected function createComponentSecond(): Form
	{
		$form = new Form();
		$form->setRenderer(new RendererPlain());

		return $form;
	}

	protected function createComponentSelf(): Form
	{
		return new RendererWaysSelfForm();
	}

	protected function createComponentOutside(): Form
	{
		$form = new Form();
		$form->setRenderer(new RendererBootstrap());

		return $form;
	}

	protected function createComponentHanded(): Form
	{
		$form = new Form();
		$form->setRenderer(new RendererBootstrap());

		return $form;
	}

	public function handleHand(): void
	{
		$this->decorate($this['handed']);
	}

	private function decorate(Form $form): void
	{
		$form->setRenderer(new RendererPlain());
	}

}
