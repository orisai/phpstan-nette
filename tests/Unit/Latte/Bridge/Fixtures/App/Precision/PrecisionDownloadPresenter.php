<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\UI\Presenter;
use Nette\Application\UI\Template;
use Nette\Bridges\ApplicationLatte\Template as BridgeTemplate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsidePdfResponse;

final class PrecisionDownloadPresenter extends Presenter
{

	use PrecisionDescriptionTrait {
		createTemplate as public traitCreateTemplate;
	}

	protected function createTemplate(?string $class = null): Template
	{
		$template = $this->traitCreateTemplate();
		assert($template instanceof BridgeTemplate);
		$template->logo = 'logo';

		return $template;
	}

	public function actionReadHelp(int $id): void
	{
		$template = $this->createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile(__DIR__ . '/templates/help-detail.latte');
		$template->download = true;
		$template->news = $id;
		$this->sendPdf($template);
	}

	public function actionReadDetail(int $id): void
	{
		$template = $this->createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile(__DIR__ . '/templates/detail.latte');
		$template->news = $id;
		$this->getPayload()->result = (string) $template;
		$this->sendPayload();
	}

	private function sendPdf(Template $template): void
	{
		$pdf = new OutsidePdfResponse($template);
		$this->sendResponse($pdf);
	}

}
