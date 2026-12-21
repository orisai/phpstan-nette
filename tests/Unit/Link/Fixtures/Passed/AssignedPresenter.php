<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Passed;

use Nette\Application\UI\Presenter;

final class AssignedPresenter extends Presenter
{

	private PassedHelper $helper;

	private PassedBaseHelper $abstract;

	/** @var PassedHelper */
	private $untypedHelper;

	public function __construct(PassedHelper $helper, PassedBaseHelper $abstract)
	{
		parent::__construct();
		$this->helper = $helper;
		$this->abstract = $abstract;
		$this->untypedHelper = $helper;
	}

	public function actionShow(string $name): void
	{
		$this->helper->assigned($this, new \stdClass());
	}

}
