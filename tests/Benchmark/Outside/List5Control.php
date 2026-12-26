<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List5Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter5');
		$form->addCheckbox('only5');
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra5x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra5x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra5x3')->setRequired();
		}
	}

}
