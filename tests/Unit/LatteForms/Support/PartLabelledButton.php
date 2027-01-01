<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Support;

use Nette\Forms\Controls\SubmitButton;
use Nette\Utils\Html;

/**
 * A button giving a label to `<label n:name>` only.
 */
final class PartLabelledButton extends SubmitButton
{

	public function getLabelPart(): Html
	{
		return Html::el('label');
	}

}
