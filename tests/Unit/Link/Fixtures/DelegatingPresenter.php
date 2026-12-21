<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class DelegatingPresenter extends Presenter
{

	private ParameterHelper $helper;

	public function __construct(ParameterHelper $helper)
	{
		parent::__construct();
		$this->helper = $helper;
	}

	public function actionShow(): void
	{
		$this->helper->read($this);
		(new ParameterHolder($this))->value();
		ParameterHelper::fromStatic($this);
		new Form($this, 'form');
		spl_object_id($this);
	}

}
