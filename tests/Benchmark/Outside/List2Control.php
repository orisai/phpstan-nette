<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List2Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter2');
		$form->addCheckbox('only2');
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra2x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra2x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra2x3')->setRequired();
		}
	}

}
