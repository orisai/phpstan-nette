<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List10Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter10');
		$form->addCheckbox('only10');
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra10x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra10x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra10x3')->setRequired();
		}
	}

}
