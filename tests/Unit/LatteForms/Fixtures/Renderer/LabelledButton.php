<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

use Nette\Forms\Controls\SubmitButton;
use Nette\Utils\Html;

/**
 * A button taking its label back: the check asks which class declares the getLabel() the macro calls.
 */
final class LabelledButton extends SubmitButton
{

	/**
	 * @param string|object|null $caption
	 */
	public function getLabel($caption = null): Html
	{
		return Html::el('label');
	}

}
