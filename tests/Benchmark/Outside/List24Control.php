<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List24Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter24');
		$form->addCheckbox('only24');
		$form['owner']->setRequired();
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra24x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra24x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra24x3')->setRequired();
		}
	}

}
