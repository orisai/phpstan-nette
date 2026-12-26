<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List13Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter13');
		$form->addCheckbox('only13');
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra13x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra13x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra13x3')->setRequired();
		}
	}

}
