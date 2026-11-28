<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\Tracing\Debug\Forms;

use Nette\Forms\Form;

interface FormConfigurator
{

	public function configure(Form $form): void;

}
