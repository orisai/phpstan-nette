<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List11Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter11');
		$form->addCheckbox('only11');
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra11x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra11x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra11x3')->setRequired();
		}
	}

}
