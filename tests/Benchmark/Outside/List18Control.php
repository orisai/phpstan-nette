<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List18Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter18');
		$form->addCheckbox('only18');
		$form['owner']->setRequired();
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra18x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra18x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra18x3')->setRequired();
		}
	}

}
