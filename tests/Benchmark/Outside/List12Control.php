<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List12Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter12');
		$form->addCheckbox('only12');
		$form['owner']->setRequired();
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra12x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra12x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra12x3')->setRequired();
		}
	}

}
