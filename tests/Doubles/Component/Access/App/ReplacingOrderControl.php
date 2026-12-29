<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Form;

final class ReplacingOrderControl extends ReplacedOrderControl
{

	private Form $given;

	public function __construct(Form $given)
	{
		$this->given = $given;
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('kept');
		$form->addCheckbox('other');
		$form->addText('nullable')->setNullable();
		$form->addText('left')->setOmitted();
		$form->addSelect('choice', null, ['a' => 'A', 'c' => 'C']);
		$form->addInteger('narrowed')->setRequired();
		$form->addText('more');
		$form->addContainer('inner')->addText('there');

		return $form;
	}

	protected function createComponentAllowed(): Form
	{
		$form = new Form();
		$form->addText('changed')->setNullable();

		return $form;
	}

	protected function createComponentUnknown(): Form
	{
		return $this->given;
	}

	protected function createComponentItems(): ItemsControl
	{
		return new class extends ItemsControl {

		};
	}

	protected function createComponentParts(): Form
	{
		$form = parent::createComponentParts();
		if ($form->isAnchored()) {
			return $form;
		}

		return new Form();
	}

}
