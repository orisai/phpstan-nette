<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\UI\Presenter;

final class PrecisionLoginCheck
{

	public bool $admin = false;

	public function checkAll(?Presenter $presenter): void
	{
		if (!$this->checkBaseConditions($presenter)) {
			return;
		}
	}

	protected function checkBaseConditions(?Presenter $presenter): bool
	{
		if ($presenter !== null && $presenter->isLinkCurrent(':Gdpr:check')) {
			return false;
		}

		if ($presenter !== null && $presenter->getAction() === 'logout') {
			return false;
		}

		if ($presenter !== null && ($presenter->getSignal() !== null || $presenter instanceof PrecisionPresenter)) {
			return false;
		}

		return !$this->admin;
	}

}
