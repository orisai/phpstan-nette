<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use ArrayAccess;
use ArrayIterator;
use ArrayObject;
use IteratorAggregate;
use LogicException;
use Nette\DI\Container;
use OriPhpstan\Nette\Support\ContainerServices;
use OriPhpstan\Nette\Support\MissingContainerService;
use SplObjectStorage;
use SplStack;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Traversable;

final class ContainerServicesTest extends BaseTestCase
{

	public function testAServiceOfAContainerExportingNoTypesIsFoundByItsFactoryMethod(): void
	{
		$container = self::container();

		self::assertNull($container->getByType(ArrayObject::class, false));
		self::assertSame($container->getService('list'), ContainerServices::get($container, ArrayObject::class));
		self::assertSame(
			$container->getService('list'),
			ContainerServices::get($container, IteratorAggregate::class),
		);
		self::assertSame(
			$container->getService('iterator'),
			ContainerServices::get($container, ArrayIterator::class),
		);
	}

	/**
	 * @param class-string $type
	 *
	 * @dataProvider provideMissing
	 */
	public function testAServiceNotGivenSaysWhy(string $type, string $reason, bool $absent): void
	{
		try {
			ContainerServices::get(self::container(), $type);
			self::fail('No service is given.');
		} catch (MissingContainerService $e) {
			self::assertSame($reason, $e->getMessage());
			self::assertSame($absent, $e->isAbsent());
		}
	}

	/**
	 * @return iterable<string, array{class-string, string, bool}>
	 */
	public static function provideMissing(): iterable
	{
		yield 'none' => [SplStack::class, 'it has no service of type SplStack', true];
		yield 'several' => [
			ArrayAccess::class,
			'none of its services of type ArrayAccess is autowired: iterator, list, broken',
			false,
		];

		yield 'failing' => [
			SplObjectStorage::class,
			'getting the service SplObjectStorage threw: Not configured.',
			false,
		];
	}

	private static function container(): Container
	{
		return new class extends Container {

			/**
			 * @return Traversable<mixed>
			 */
			public function createServiceOther(): Traversable
			{
				return new ArrayIterator([]);
			}

			public function createServiceCount(): int
			{
				return 1;
			}

			/**
			 * @return ArrayIterator<int, mixed>
			 */
			public function createServiceIterator(): ArrayIterator
			{
				return new ArrayIterator([]);
			}

			/**
			 * @return ArrayObject<int, mixed>
			 */
			public function createServiceList(): ArrayObject
			{
				return new ArrayObject();
			}

			/**
			 * @return SplObjectStorage<object, mixed>
			 */
			public function createServiceBroken(): SplObjectStorage
			{
				throw new LogicException('Not configured.');
			}

		};
	}

}
