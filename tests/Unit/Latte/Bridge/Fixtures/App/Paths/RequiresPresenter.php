<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths;

use Nette\Application\Attributes\Requires;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * @property-read DefaultTemplate $template
 */
#[Requires(actions: ['default', 'show', 'post'])]
final class RequiresPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->template->shown = 'default';
	}

	public function actionEdit(): void
	{
		$this->template->shown = 'edit';
	}

	#[Requires(actions: 'default')]
	public function actionShow(): void
	{
		$this->template->shown = 'show';
	}

	#[Requires(methods: 'POST')]
	public function actionPost(): void
	{
		$this->template->shown = 'post';
	}

}
