<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List3Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter3');
		$form->addCheckbox('only3');
		$form['owner']->setRequired();
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra3x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra3x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra3x3')->setRequired();
		}
	}

}
