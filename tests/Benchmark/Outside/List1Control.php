<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List1Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter1');
		$form->addCheckbox('only1');
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra1x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra1x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra1x3')->setRequired();
		}
	}

}
