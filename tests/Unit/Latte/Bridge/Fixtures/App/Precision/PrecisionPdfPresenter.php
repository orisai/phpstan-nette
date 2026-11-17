<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\BadRequestException;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter;
use Nette\Application\UI\Template;
use Nette\Bridges\ApplicationLatte\Template as BridgeTemplate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsidePdfResponse;

final class PrecisionPdfPresenter extends Presenter
{

	public bool $signedIn = false;

	public function startup(): void
	{
		parent::startup();
		if (!$this->signedIn) {
			$this->redirect('Sign:in');
		}
	}

	protected function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->logo = 'logo';

		return $template;
	}

	public function actionHelp(int $id): void
	{
		$template = $this->createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile(__DIR__ . '/templates/help.latte');
		$template->download = true;
		if ($id > 1) {
			$template->extra = $id;
		}

		$this->sendPdf($template);
	}

	public function actionInstruction(int $id): void
	{
		$template = $this->createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile(__DIR__ . '/templates/instruction.latte');
		if ($id === 0) {
			$this->fail();
		}

		$template->project = 'project';
		$this->sendPdf($template);
	}

	public function actionPreview(): void
	{
		$template = $this->createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile(__DIR__ . '/templates/preview.latte');
		$template->title = 'preview';
		$this->sendResponse(new TextResponse($template));
	}

	public function actionMail(): void
	{
		$template = $this->createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile(__DIR__ . '/templates/mail.latte');
		$template->greeting = 'hello';
		$this->sendJson(['html' => (string) $template]);
	}

	private function fail(): void
	{
		throw new BadRequestException();
	}

	private function sendPdf(Template $template): void
	{
		$this->sendResponse(new OutsidePdfResponse($template));
	}

}
