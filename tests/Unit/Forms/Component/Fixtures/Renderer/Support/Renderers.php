<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Renderer;

use Nette\Forms\Form;
use Nette\Forms\FormRenderer;
use Nette\Forms\Rendering\DefaultFormRenderer;

class RendererBootstrap extends DefaultFormRenderer
{

	public function renderCard(): string
	{
		return '';
	}

}

final class RendererPlain implements FormRenderer
{

	public function render(Form $form, ?string $mode = null): string
	{
		return '';
	}

}
