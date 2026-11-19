<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\Responses\JsonResponse;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class UnsentSetupPresenter extends Presenter
{

	public bool $flag = false;

	protected function startup(): void
	{
		parent::startup();
		$this->template->everywhere = 1;
	}

	public function actionExport(): void
	{
		$this->template->exported = 1;
		$this->template->setFile(__DIR__ . '/unsent-export.latte');
		$this->prepare();
		$this->sendJson(['ok' => true]);
	}

	public function actionCsv(): void
	{
		$this->prepare();
		$this->sendPayload();
	}

	public function actionLeave(): void
	{
		if ($this->flag) {
			$this->template->leaving = 1;
			$this->redirect('this');
		}

		$this->template->staying = 1;
	}

	public function actionResponse(): void
	{
		$this->template->responded = 1;
		$this->sendResponse(new TextResponse($this->template));
	}

	public function actionOther(): void
	{
		$this->template->other = 1;
		$this->sendResponse(new JsonResponse([]));
	}

	public function actionShown(): void
	{
		$this->template->shown = 1;
	}

	public function actionRendered(): void
	{
		$this->template->rendered = 1;
		$this->getPayload()->html = (string) $this->template;
		$this->sendPayload();
	}

	public function actionGone(): void
	{
		$this->redirect('this');
		$this->template->afterRedirect = 1;
	}

	private function prepare(): void
	{
		$this->template->prepared = 1;
	}

}
