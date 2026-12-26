<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List4Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter4');
		$form->addCheckbox('only4');
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra4x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra4x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra4x3')->setRequired();
		}
	}

}
