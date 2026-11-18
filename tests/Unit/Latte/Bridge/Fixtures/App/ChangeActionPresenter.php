<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class ChangeActionPresenter extends Presenter
{

	public bool $editing = false;

	protected function startup(): void
	{
		parent::startup();
		if ($this->editing) {
			$this->changeAction('edit');
		}
	}

	/**
	 * @param mixed $element
	 */
	public function checkRequirements($element): void
	{
		parent::checkRequirements($element);
		$this->template->checked = true;
	}

	public function actionDefault(): void
	{
		$this->template->fromDefault = 1;
	}

	public function actionEdit(): void
	{
		$this->template->fromEdit = 1;
	}

	protected function beforeRender(): void
	{
		parent::beforeRender();
		if ($this->editing) {
			$this->switch('other');
		}
	}

}
