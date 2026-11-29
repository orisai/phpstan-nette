<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Inject\Fixtures\CallInjects;

use Nette\DI\Container;
use Tests\OriPhpstan\Nette\Unit\Dic\Inject\Fixtures\InjectedService;

final class InjectsByHand
{

	public function create(Container $container): InjectedService
	{
		$service = new InjectedService();
		$container->callInjects($service);

		return $service;
	}

}
