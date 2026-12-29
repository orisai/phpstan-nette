<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class CreatorPresenter extends Presenter
{

	private OrderForm $kept;

	public function __construct(OrderForm $kept)
	{
		parent::__construct();
		$this->kept = $kept;
	}

	public function actionDefault(): void
	{
		$this->kept->setDefaults([]);
		$this['order']->getValues();
	}

	protected function createComponentOrder(): OrderForm
	{
		$form = new OrderForm();
		$form->fill();
		$form->setDefaults([]);
		$form['note']->setDisabled();
		$form->addText('extra');
		$form->onOrder[] = static function (): void {
		};
		$form->onSuccess[] = function (OrderForm $form): void {
			$form->getValues();
		};

		return $form;
	}

	protected function createComponentPlain(): Form
	{
		$form = new Form();
		$form->setDefaults([]);
		$form['order'] = new OrderControl();
		$form['order']['form']->setDefaults([]);

		return $form;
	}

}
