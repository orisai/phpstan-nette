<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Adds;

use OriPhpstan\Nette\Component\Adds\ComponentTypes;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

// A collection may contain a component where a value of it, at any depth, may be one; a recursive type ends where it
// unfolds to itself, whether its leaves include a component or are data only.
final class ComponentTypesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAComponentIsJudgedByItsObjectPart(): void
	{
		$resolver = self::getContainer()->getByType(TypeStringResolver::class);
		$reflection = self::getContainer()->getByType(ReflectionProvider::class);
		$cases = [
			'Nette\ComponentModel\IComponent' => true,
			'Nette\Application\UI\Form|null' => true,
			'object' => true,
			'Unknown\NotAClass' => true,
			'mixed' => false,
			'stdClass' => false,
			'array<Nette\ComponentModel\IComponent>' => false,
			'string' => false,
		];
		foreach ($cases as $type => $expected) {
			self::assertSame($expected, ComponentTypes::isComponent($resolver->resolve($type), $reflection), $type);
		}
	}

	public function testACollectionMayContainAComponentAtAnyDepth(): void
	{
		$resolver = self::getContainer()->getByType(TypeStringResolver::class);
		$reflection = self::getContainer()->getByType(ReflectionProvider::class);
		$cases = [
			'array<Nette\ComponentModel\IComponent>' => true,
			'list<Nette\Application\UI\Control>' => true,
			'iterable<Nette\ComponentModel\IComponent>' => true,
			'Traversable<Nette\ComponentModel\IComponent>' => true,
			'ArrayIterator<int, Nette\ComponentModel\IComponent>' => true,
			'array{form: Nette\Application\UI\Form}' => true,
			'array<string, array<int, list<Nette\ComponentModel\IComponent>>>' => true,
			'array<string, string|Nette\ComponentModel\IComponent>' => true,
			'array<mixed>' => false,
			'array<string, list<int>>' => false,
			'array{title: string}' => false,
			'Nette\ComponentModel\IComponent' => false,
			'mixed' => false,
		];
		foreach ($cases as $type => $expected) {
			self::assertSame(
				$expected,
				ComponentTypes::mayContainComponent($resolver->resolve($type), $reflection),
				$type,
			);
		}
	}

	public function testARecursiveTypeEnds(): void
	{
		$resolver = self::getContainer()->getByType(TypeStringResolver::class);
		$reflection = self::getContainer()->getByType(ReflectionProvider::class);
		$cases = [
			'__recursive<array<string, Nette\ComponentModel\IComponent|__recursion>>' => true,
			'__recursive<array{title: string, children: list<__recursion>, form: Nette\Application\UI\Form}>' => true,
			'__recursive<list<__recursive<array{up: __recursion<2>, item: Nette\ComponentModel\IComponent}>>>' => true,
			'__recursive<array<string, string|__recursion>>' => false,
			'__recursive<array{title: string, children: list<__recursion>}>' => false,
			'__recursive<list<list<__recursion>>>' => false,
		];
		foreach ($cases as $type => $expected) {
			self::assertSame(
				$expected,
				ComponentTypes::mayContainComponent($resolver->resolve($type), $reflection),
				$type,
			);
		}
	}

}
