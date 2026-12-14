<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Shape;

use ArrayAccess;
use Closure;
use Exception;
use InvalidArgumentException;
use LogicException;
use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\ComponentModel\Container;
use Nette\Forms\Form;
use OriPhpstan\Nette\Component\Shape\ExistenceGuard;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Throwable;
use function class_implements;
use function class_parents;
use function get_class;

/**
 * A read of a child a container does not hold throws exactly ExistenceGuard::THROWN on the installed line, so a catch
 * of it or of a supertype handles the read.
 */
final class ExistenceGuardRuntimeParityTest extends BaseTestCase
{

	public function testAMissingChildThrowsTheGuardedClass(): void
	{
		$containers = [new Container(), new class extends Control {

		}, new class extends Presenter {

		}, new Form()];
		foreach ($containers as $container) {
			foreach (['missing', 'missing-child'] as $name) {
				self::assertSame(
					ExistenceGuard::THROWN,
					self::thrownBy(static fn () => $container->getComponent($name)),
				);
				if (!$container instanceof ArrayAccess) {
					continue;
				}

				self::assertSame(ExistenceGuard::THROWN, self::thrownBy(static fn () => $container[$name]));
				self::assertSame(ExistenceGuard::THROWN, self::thrownBy(static fn () => $container->offsetGet($name)));
			}
		}
	}

	public function testItsSupertypesCatchIt(): void
	{
		$supertypes = (array) class_parents(ExistenceGuard::THROWN) + (array) class_implements(ExistenceGuard::THROWN);
		// phpcs:ignore SlevomatCodingStandard.Exceptions.ReferenceThrowableOnly.ReferencedGeneralException
		foreach ([InvalidArgumentException::class, LogicException::class, Exception::class, Throwable::class] as $super) {
			self::assertArrayHasKey($super, $supertypes);
		}
	}

	/**
	 * @param Closure(): mixed $read
	 */
	private static function thrownBy(Closure $read): ?string
	{
		try {
			$read();
		} catch (Throwable $e) {
			return get_class($e);
		}

		return null;
	}

}
