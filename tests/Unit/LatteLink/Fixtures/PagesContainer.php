<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\PresenterFactory;
use Nette\DI\Container;

final class PagesContainer extends Container
{

	private PresenterFactory $factory;

	public function __construct()
	{
		parent::__construct();
		$this->factory = new PresenterFactory();
		$this->factory->setMapping([
			'Pages' => 'Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule\*Presenter',
			'Own' => 'Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures\*Presenter',
		]);
	}

	public function getByType(string $type, bool $throw = true): ?object
	{
		return $this->factory instanceof $type ? $this->factory : null;
	}

}
