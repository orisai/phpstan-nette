<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Adds;

use OriPhpstan\Nette\Component\Adds\ClassProfiles;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

// A type no object is takes no class, whatever compound type spells it: an array refined by accessories, and a
// recursive array alias (a compound type once PHPStan ships recursive types) are no possible container.
final class ClassProfilesAtomsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testACompoundTypeOfNoObjectHasNoClass(): void
	{
		$resolver = self::getContainer()->getByType(TypeStringResolver::class);
		foreach (['non-empty-array<string, int>', 'non-empty-list<array{title: string}>', 'non-empty-string'] as $type) {
			self::assertSame([], ClassProfiles::ofParameter($resolver->resolve($type)), $type);
			self::assertSame([], ClassProfiles::ofValue($resolver->resolve($type)), $type);
		}

		self::assertNull(ClassProfiles::ofValue($resolver->resolve('iterable<int>')));
	}

}
