<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedForms;

use Nette\Application\UI\Form;
use Nette\Bridges\ApplicationLatte\Template;

final class TypedTemplate extends Template
{

	public Form $form;

	public ?Form $other = null;

}
