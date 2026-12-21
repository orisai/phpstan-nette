<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link;

use Nette\DI\Container;
use OriPhpstan\Nette\Link\Target\ParameterReads;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\ContainerReadingPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\OneFilePresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\PropertyActionPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\StateActionPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\StateReadingPresenter;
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

	/**
	 * @return iterable<string, array{class-string, bool}>
	 */
	public static function provideActionReads(): iterable
	{
		yield 'an offset of $this->params' => [PropertyActionPresenter::class, true];
		yield 'an offset of the parameter of loadState()' => [StateActionPresenter::class, true];
		yield 'another offset of the parameter of loadState()' => [StateReadingPresenter::class, false];
	}

	/**
	 * @param class-string $className
	 *
	 * @dataProvider provideActionReads
	 */
	public function testTheActionIsReadByName(string $className, bool $reads): void
	{
		$class = self::createReflectionProvider()->getClass($className);

		self::assertSame($reads, (new ParameterReads(self::getParser()))->readsAction($class)[0]);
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
