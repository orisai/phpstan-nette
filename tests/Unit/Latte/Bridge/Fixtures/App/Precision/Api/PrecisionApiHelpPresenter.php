<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\Api;

use Nette\Bridges\ApplicationLatte\Template;

final class PrecisionApiHelpPresenter extends PrecisionApiSecuredPresenter
{

	use PrecisionApiDescriptionHelper;

	private PrecisionApiInput $news;

	public function __construct(PrecisionApiInput $news)
	{
		parent::__construct();
		$this->news = $news;
	}

	private function validateReadDetail(): void
	{
		$this->getInput()->field('id')->validateInteger();
	}

	public function actionReadDetail(int $id): void
	{
		$this->validateReadDetail();
		$entity = $this->news->field((string) $id);
		$template = $this->createTemplate();
		assert($template instanceof Template);
		$template->setFile(__DIR__ . '/templates/api-detail.latte');
		$template->news = $entity;
		$this->getPayload()->result = (string) $template;
		$this->sendPayload();
	}

}
