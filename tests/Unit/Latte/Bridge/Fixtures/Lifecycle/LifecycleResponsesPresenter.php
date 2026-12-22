<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Lifecycle;

use Nette\Application\Response;
use Nette\Application\UI\Presenter;

final class LifecycleResponsesPresenter extends Presenter
{

	public function actionJson(bool $first): void
	{
		if ($first) {
			$this->template->setFile(__DIR__ . '/lifecycle.latte');
		} else {
			$this->template->setFile(__DIR__ . '/other.latte');
		}

		$this->sendJson([]);
	}

	public function actionPayload(bool $first): void
	{
		if ($first) {
			$this->template->setFile(__DIR__ . '/lifecycle.latte');
		}

		$this->sendPayload();
	}

	public function actionResponse(bool $first, Response $response): void
	{
		if ($first) {
			$this->template->setFile(__DIR__ . '/lifecycle.latte');
		} else {
			$this->template->setFile(__DIR__ . '/other.latte');
		}

		$this->sendResponse($response);
	}

	public function actionTemplate(bool $first): void
	{
		if ($first) {
			$this->template->setFile(__DIR__ . '/lifecycle.latte');
		}

		$this->sendTemplate($this->createTemplate());
	}

	public function renderBeside(bool $json): void
	{
		if ($json) {
			$this->sendJson([]);
		}

		$this->template->setFile(__DIR__ . '/other.latte');
	}

}
