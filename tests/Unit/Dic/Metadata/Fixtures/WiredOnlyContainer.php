<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Metadata\Fixtures;

use Nette\DI\Container;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\ChildService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\FooService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\ParentService;

/**
 * A container whose service method declares no class: the wiring lists the service under its parent class first.
 */
final class WiredOnlyContainer extends Container
{

	public function __construct()
	{
		parent::__construct();
		$this->wiring = [ParentService::class => [['made']], ChildService::class => [['made']]];
	}

	public function createServiceMade(): object
	{
		return new ChildService(new FooService());
	}

}
