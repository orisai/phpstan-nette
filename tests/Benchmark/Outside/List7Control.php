<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List7Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter7');
		$form->addCheckbox('only7');
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra7x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra7x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra7x3')->setRequired();
		}
	}

}
