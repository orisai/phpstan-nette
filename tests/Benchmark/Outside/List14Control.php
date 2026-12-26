<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List14Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter14');
		$form->addCheckbox('only14');
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra14x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra14x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra14x3')->setRequired();
		}
	}

}
