<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\SubModule;

use Nette\Application\UI\Presenter;

class ChosenPresenter extends Presenter
{

	public function links(): void
	{
		$this->link($this->kept());
		$this->link($this->overridden());
		$this->link(static::kept());
		$this->link(self::overridden());
		$this->link($this->through());
	}

	public static function kept(): string
	{
		return ':Sub:Sign:in';
	}

	public static function overridden(): string
	{
		return ':Sub:Sign:in';
	}

	private function through(): string
	{
		return static::overridden();
	}

}
