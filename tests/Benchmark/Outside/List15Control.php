<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List15Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter15');
		$form->addCheckbox('only15');
		$form['owner']->setRequired();
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra15x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra15x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra15x3')->setRequired();
		}
	}

}
