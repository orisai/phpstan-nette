<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\Api;

use Nette\Application\BadRequestException;
use Nette\Application\UI\Presenter;
use RuntimeException;
use Throwable;

abstract class PrecisionApiResourcePresenter extends Presenter
{

	protected PrecisionApiAuthentication $authentication;

	private ?PrecisionApiInput $input = null;

	public function injectResource(PrecisionApiAuthentication $authentication): void
	{
		$this->authentication = $authentication;
	}

	protected function startup(): void
	{
		parent::startup();
		$this->autoCanonicalize = false;
	}

	protected function beforeRender(): void
	{
		$this->sendPayload();
	}

	/**
	 * @param mixed $element
	 */
	public function checkRequirements($element, bool $auth = true): void
	{
		try {
			parent::checkRequirements($element);
		} catch (BadRequestException $e) {
			$this->sendErrorResource($e);
		}

		if ($auth) {
			try {
				$this->authentication->authenticate();
			} catch (RuntimeException $e) {
				$this->sendErrorResource($e);
			}
		}
	}

	/**
	 * @return never
	 */
	protected function sendErrorResource(Throwable $exception): void
	{
		if ($exception instanceof BadRequestException) {
			$this->sendJson(['error' => $exception->getMessage()]);
		}

		$this->getHttpResponse()->setCode(500);
		$this->sendJson(['code' => 500]);
	}

	protected function getInput(): PrecisionApiInput
	{
		if ($this->input === null) {
			try {
				$this->input = new PrecisionApiInput((array) $this->getHttpRequest()->getQuery());
			} catch (RuntimeException $e) {
				$this->sendErrorResource($e);
			}
		}

		return $this->input;
	}

}
