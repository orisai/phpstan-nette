<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer;

use Nette\Application\UI\Form;
use Nette\Forms\FormRenderer;
use function PHPStan\dumpType;

/**
 * @property-read FormRenderer $renderer
 */
final class RendererPropertyForm extends Form
{

}

/**
 * @property-read RendererBootstrap $renderer
 */
final class RendererPropertyStatedForm extends Form
{

}

final class RendererPropertyOwnForm extends Form
{

	public FormRenderer $renderer;

}

final class RendererProperty
{

	public function reads(RendererPropertyForm $given, RendererPropertyStatedForm $stated): void
	{
		$form = new RendererPropertyForm();
		dumpType($form->renderer); // => Nette\Forms\Rendering\DefaultFormRenderer
		$form->setRenderer(new RendererBootstrap());
		dumpType($form->renderer); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap

		dumpType($given->renderer); // => Nette\Forms\FormRenderer
		if ($given->renderer instanceof RendererPlain) {
			dumpType($given->renderer); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererPlain
		}

		dumpType($stated->renderer); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer\RendererBootstrap

		$own = new RendererPropertyOwnForm();
		$own->setRenderer(new RendererPlain());
		dumpType($own->renderer); // => Nette\Forms\FormRenderer
	}

}
