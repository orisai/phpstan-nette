<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FormRenderer;

use Nette\Application\UI\Form;
use Nette\Forms\Rendering\DefaultFormRenderer;

class CardRenderer extends DefaultFormRenderer
{

	public function renderCard(): string
	{
		return '';
	}

}

interface FormConfigurator
{

	public function configure(Form $form): void;

}
