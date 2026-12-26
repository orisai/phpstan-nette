<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List22Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter22');
		$form->addCheckbox('only22');
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra22x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra22x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra22x3')->setRequired();
		}
	}

}
