<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List9Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter9');
		$form->addCheckbox('only9');
		$form['owner']->setRequired();
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra9x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra9x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra9x3')->setRequired();
		}
	}

}
