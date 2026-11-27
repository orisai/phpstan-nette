<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Index;

use Nette\Application\UI\Control;
use OriPhpstan\Nette\Component\Adds\AddFacts;
use OriPhpstan\Nette\Component\Adds\DeclaredHierarchy;
use OriPhpstan\Nette\Forms\Index\SubclassUniverse;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Forms\Index\Fixtures\Subclass\SubclassBase;
use Tests\OriPhpstan\Nette\Unit\Forms\Index\Fixtures\Subclass\SubclassMiddle;
use Tests\OriPhpstan\Nette\Unit\Forms\Index\Fixtures\Subclass\SubclassOne;
use Tests\OriPhpstan\Nette\Unit\Forms\Index\Fixtures\Subclass\SubclassTwo;
use function array_keys;
use function sort;

// The subclass set of an abstract owner is computed on every run its answer is validated in (the coordinator's
// restore included), so it reflects only the declared classes that may derive from the owner, never every
// first-party class.
final class SubclassUniverseTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testOnlyTheClassesThatMayDeriveAreReflected(): void
	{
		$declarations = [
			[DeclaredHierarchy::CLASS_, SubclassBase::class, [Control::class], [], []],
			[DeclaredHierarchy::CLASS_, SubclassMiddle::class, [SubclassBase::class], [], []],
			[DeclaredHierarchy::CLASS_, SubclassOne::class, [SubclassMiddle::class], [], []],
			[DeclaredHierarchy::CLASS_, SubclassTwo::class, [SubclassBase::class], [], []],
		];
		for ($i = 0; $i < 20; $i++) {
			$declarations[] = [DeclaredHierarchy::CLASS_, 'Unrelated\Control' . $i, [Control::class], [], []];
		}

		$facts = $this->createStub(AddFacts::class);
		$facts->method('declarations')->willReturn($declarations);

		$real = self::createReflectionProvider();
		$reflected = [];
		$reflection = $this->createStub(ReflectionProvider::class);
		$reflection->method('hasClass')->willReturnCallback(
			static function (string $name) use ($real, &$reflected): bool {
				$reflected[$name] = true;

				return $real->hasClass($name);
			},
		);
		$reflection->method('getClass')->willReturnCallback(
			static fn (string $name): ClassReflection => $real->getClass($name),
		);

		$universe = new SubclassUniverse($facts, $reflection);

		self::assertSame(
			[SubclassOne::class, SubclassTwo::class],
			$universe->concreteSubclassesOf(SubclassBase::class),
		);
		$names = array_keys($reflected);
		sort($names);
		self::assertSame(
			[Control::class, SubclassBase::class, SubclassMiddle::class, SubclassOne::class, SubclassTwo::class],
			$names,
		);
	}

}
