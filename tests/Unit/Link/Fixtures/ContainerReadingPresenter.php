<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;
use Nette\DI\Container;

final class ContainerReadingPresenter extends Presenter
{

	private Container $container;

	public function __construct(Container $container)
	{
		parent::__construct();
		$this->container = $container;
	}

	public function actionShow(string $key): void
	{
		$this->container->getParameters();
		$this->settings()->getParameters()['debugMode'];
		$this->settings()->getParameter($key);
		$this->getPresenter()->getParameter('fromPresenter');
	}

	private function settings(): Container
	{
		return $this->container;
	}

}
