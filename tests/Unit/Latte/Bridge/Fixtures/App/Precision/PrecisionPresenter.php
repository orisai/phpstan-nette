<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\UI\Link;
use Nette\Application\UI\Presenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideKeeper;

final class PrecisionPresenter extends Presenter
{

	public PrecisionLoginCheck $loginCheck;

	public ?Link $exportLink = null;

	public ?OutsideKeeper $keeper = null;

	protected function startup(): void
	{
		parent::startup();
		$this->loginCheck->checkAll($this);
	}

	public function renderKeep(): void
	{
		new OutsideKeeper($this);
		$this->template->shown = 1;
	}

	public function renderKept(): void
	{
		$this->keeper = new OutsideKeeper($this);
		$this->template->shown = 1;
	}

	public function renderDefault(): void
	{
		$this->exportLink = new Link($this, 'export!', ['id' => 1]);
		$this->template->shown = 1;
	}

}
