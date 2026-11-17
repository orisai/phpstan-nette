<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\Response;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\Template;
use RuntimeException;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideNever;
use function strtoupper;

/**
 * @property-read Template $template
 */
final class PrecisionNeverPresenter extends Presenter
{

	public bool $failing = false;

	public function actionNoted(): void
	{
		$this->sendNoted();
	}

	public function actionFailed(): void
	{
		if ($this->failing) {
			$this->fail();
		}

		$this->template->afterFail = 1;
	}

	public function actionOverride(): void
	{
		$this->template->setFile(__DIR__ . '/never/override.latte');
		$this->template->beforeSend = 1;
		$this->sendResponse(new TextResponse($this->template));
	}

	public function actionVendor(): void
	{
		$this->template->setFile(__DIR__ . '/never/vendor.latte');
		$this->template->beforeVendor = 1;
		OutsideNever::finish($this->template);
	}

	public function actionStopped(): void
	{
		$this->template->setFile(__DIR__ . '/never/stopped.latte');
		OutsideNever::stop($this->template);
		$this->template->afterStop = 1;
	}

	public function sendResponse(Response $response): void
	{
		$this->template->inOverride = 1;
		parent::sendResponse($response);
	}

	/**
	 * @return never
	 */
	private function sendNoted(): void
	{
		$this->template->setFile(__DIR__ . '/never/noted.latte');
		$this->template->noted = 1;
		$this->template->addFilter('noted', static fn (string $value): string => strtoupper($value));
		$this->sendTemplate();
	}

	/**
	 * @return never
	 */
	private function fail(): void
	{
		throw new RuntimeException('Failed.');
	}

}
