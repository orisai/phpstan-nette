<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List6Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter6');
		$form->addCheckbox('only6');
		$form['owner']->setRequired();
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra6x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra6x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra6x3')->setRequired();
		}
	}

}
