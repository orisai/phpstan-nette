<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;

final class List19Control extends ListControl
{

	protected function addFilters(Form $form): void
	{
		$form->addText('filter19');
		$form->addCheckbox('only19');
		if ($this->getParameter('c1') !== null) {
			$form->addText('extra19x1')->setRequired();
		}

		if ($this->getParameter('c2') !== null) {
			$form->addText('extra19x2')->setRequired();
		}

		if ($this->getParameter('c3') !== null) {
			$form->addText('extra19x3')->setRequired();
		}
	}

}
