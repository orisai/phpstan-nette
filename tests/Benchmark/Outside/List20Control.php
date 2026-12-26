<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List20Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter20');
		$form->addCheckbox('only20');
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra20x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra20x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra20x3')->setRequired();
		}
	}

}
