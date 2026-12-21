<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class OpaqueDelegatingPresenter extends Presenter
{

	private ParameterReader $reader;

	public function __construct(ParameterReader $reader)
	{
		parent::__construct();
		$this->reader = $reader;
	}

	public function actionShow(): void
	{
		$this->reader->read($this);
	}

}
