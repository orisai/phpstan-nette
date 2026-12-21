<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer;

use Nette\Application\UI\Form;
use Nette\Forms\FormRenderer;
use function PHPStan\dumpType;

final class RendererNarrowingForm extends Form
{

	public function getRenderer(): RendererBootstrap
	{
		return new RendererBootstrap();
	}

}

final class RendererWideningForm extends Form
{

	public function getRenderer(): FormRenderer
	{
		return new RendererPlain();
	}

}

final class RendererWrappingForm extends Form
{

	/**
	 * @return static
	 */
	public function setRenderer(?FormRenderer $renderer)
	{
		parent::setRenderer(new RendererPlain());

		return $this;
	}

}

final class RendererOverrides
{

	public function reads(): void
	{
		$narrowing = new RendererNarrowingForm();
		$narrowing->setRenderer(new RendererPlain());
		dumpType($narrowing->getRenderer()); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap

		$widening = new RendererWideningForm();
		$widening->setRenderer(new RendererBootstrap());
		dumpType($widening->getRenderer()); // => Nette\Forms\FormRenderer

		$wrapping = new RendererWrappingForm();
		$wrapping->setRenderer(new RendererBootstrap());
		dumpType($wrapping->getRenderer()); // => Nette\Forms\FormRenderer

		$joined = mt_rand(0, 1) === 1 ? new RendererWrappingForm() : new Form();
		dumpType($joined->getRenderer()); // => Nette\Forms\FormRenderer
	}

}
