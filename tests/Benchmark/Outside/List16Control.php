<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List16Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter16');
		$form->addCheckbox('only16');
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra16x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra16x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra16x3')->setRequired();
		}
	}

}
