<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Template;
use stdClass;

final class SetFileReceiverFilterPresenter
{

	/** @var Template|stdClass */
	public $template;

	private UnrelatedSetFileServiceFixture $agreementFactory;

	public function __construct(UnrelatedSetFileServiceFixture $agreementFactory)
	{
		$this->agreementFactory = $agreementFactory;
	}

	public function actionDefault(): void
	{
		$this->template->setFile(__DIR__ . '/real.latte');
	}

	/**
	 * A setFile() on a non-template receiver held in a method-local variable assigned from a factory call.
	 */
	public function createComponentUploadDocument(): void
	{
		$service = $this->agreementFactory->create();
		$service->setFile('uploadAgreement');
	}

}
