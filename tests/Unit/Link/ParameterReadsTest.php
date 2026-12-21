<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link;

use Nette\DI\Container;
use OriPhpstan\Nette\Link\Target\ParameterReads;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\ContainerReadingPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\OneFilePresenter;
use function realpath;

final class ParameterReadsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const FILE = __DIR__ . '/Fixtures/OneFilePresenter.php';

	public function testTheReadsOfAParentDeclaredInTheSameFileCount(): void
	{
		$reads = new ParameterReads(self::getParser());
		$class = self::createReflectionProvider()->getClass(OneFilePresenter::class);

		self::assertSame([['action', 'token'], [realpath(self::FILE)]], $reads->of($class));
		self::assertSame([true, [realpath(self::FILE)]], $reads->readsAction($class));
	}

	public function testAReceiverTypedAsNoComponentNorRequestIsNoReadAndItsClassFileIsTracked(): void
	{
		$reads = new ParameterReads(self::getParser());
		$provider = self::createReflectionProvider();
		$class = $provider->getClass(ContainerReadingPresenter::class);
		$container = $provider->getClass(Container::class)->getFileName();

		self::assertSame(
			[['fromPresenter'], [realpath(__DIR__ . '/Fixtures/ContainerReadingPresenter.php'), $container]],
			$reads->of($class),
		);
	}

}
