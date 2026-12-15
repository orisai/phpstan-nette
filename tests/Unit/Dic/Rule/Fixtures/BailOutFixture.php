<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Rule\Fixtures;

use Nette\DI\Container;

final class BailOutFixture
{

	public function run(Container $container, object $other): void
	{
		$other->getService('nonexistent');
		$other->findByTag('no.such.tag');
		$other->getByType('Tests\Nowhere\Unknown');

		$container->getService();
		$container->findByTag();
		$container->getByType();

		$container->getService(''); // error: nowhere
	}

}
