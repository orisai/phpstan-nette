<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class ConstructorViewPresenter extends Presenter
{

	public function __construct()
	{
		parent::__construct();
		$this->setView('fromConstructor');
	}

	public function injectView(): void
	{
		$this->changeAction('fromInject');
	}

	public function injectFile(): void
	{
		$this->template->setFile(__DIR__ . '/constructor-view.latte');
	}

	public function actionDefault(): void
	{
	}

	public function actionEdit(): void
	{
	}

}
