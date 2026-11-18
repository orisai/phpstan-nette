<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Inject;

use Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures\InjectContainerFactory;
use Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures\InjectDependency;
use Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures\InjectProbeChild;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use const PHP_VERSION_ID;

// What nette/di's InjectExtension does to a service created with inject enabled, on the installed nette/di: the public
// inject methods run after the constructor, and the public properties marked with @inject (and #[Inject] on PHP 8)
// are filled - the members the library declares to PHPStan as initialising.
final class InjectMembersParityTest extends BaseTestCase
{

	public function testInjectMethodsAndPropertiesAreCalledAndFilled(): void
	{
		$container = InjectContainerFactory::create();
		$probe = $container->getByType(InjectProbeChild::class);
		$dependency = $container->getByType(InjectDependency::class);

		self::assertSame($dependency, $probe->fromMethod);
		self::assertSame($dependency, $probe->fromParentMethod);
		// Ordered by the class declaring each, ancestors first; an overridden one is the descendant's.
		self::assertSame(['child', 'fromParent'], $probe->order);
		self::assertNull($probe->fromProtected, 'a protected inject method is not called');
		self::assertSame($dependency, $probe->annotated);
		if (PHP_VERSION_ID >= 80_000) {
			self::assertSame($dependency, $probe->attributed);
		}
	}

}
