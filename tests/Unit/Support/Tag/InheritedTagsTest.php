<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support\Tag;

use OriPhpstan\Nette\Support\Tag\InheritedTags;
use OriPhpstan\Nette\Support\Tag\TagDeclaration;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures\LabelTag;
use Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures\Leaf;
use function array_map;

final class InheritedTagsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @return array{own: string|null, inherited: list<string>, effective: string|null, conflicting: bool}
	 */
	private function resolve(string $method): array
	{
		$resolved = InheritedTags::resolve(
			new LabelTag(),
			self::createReflectionProvider()->getClass(Leaf::class)->getNativeMethod($method),
		);
		$own = $resolved->getOwn();
		$effective = $resolved->getEffective();

		return [
			'own' => $own === null ? null : self::describe($own),
			'inherited' => array_map(
				static fn (TagDeclaration $d): string => self::describe($d),
				$resolved->getInherited(),
			),
			'effective' => $effective === null ? null : self::describe($effective),
			'conflicting' => $resolved->isConflicting(),
		];
	}

	private static function describe(TagDeclaration $declaration): string
	{
		$value = $declaration->getValue();

		return $declaration->describeMethod() . ' ' . ($value === null ? 'invalid' : $value->describe());
	}

	public function testOwnTagIsInEffect(): void
	{
		$own = 'Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures\Leaf::own() black';
		self::assertSame(
			['own' => $own, 'inherited' => [], 'effective' => $own, 'conflicting' => false],
			$this->resolve('own'),
		);
	}

	public function testAGrandparentsTagReachesThroughAnUntaggedParent(): void
	{
		$root = 'Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures\Root::tagged() red';
		self::assertSame(
			['own' => null, 'inherited' => [$root], 'effective' => $root, 'conflicting' => false],
			$this->resolve('tagged'),
		);
	}

	public function testAnInvalidInheritedTagIsKeptButHasNoEffect(): void
	{
		$root = 'Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures\Root::invalid() invalid';
		self::assertSame(
			['own' => null, 'inherited' => [$root], 'effective' => null, 'conflicting' => false],
			$this->resolve('invalid'),
		);
	}

	public function testAPrivateMethodAndAConstructorAreNoOverride(): void
	{
		$none = ['own' => null, 'inherited' => [], 'effective' => null, 'conflicting' => false];
		self::assertSame($none, $this->resolve('hidden'));
		self::assertSame($none, $this->resolve('__construct'));
	}

	public function testAnInterfaceMethodsTagIsInherited(): void
	{
		$interface = 'Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures\Labelled::fromInterface() green';
		self::assertSame(
			['own' => null, 'inherited' => [$interface], 'effective' => $interface, 'conflicting' => false],
			$this->resolve('fromInterface'),
		);
	}

	public function testDisagreeingSourcesConflictAndAgreeingOnesDoNot(): void
	{
		$prefix = 'Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures\\';
		self::assertSame(
			[
				'own' => null,
				'inherited' => [$prefix . 'Root::conflicting() red', $prefix . 'Labelled::conflicting() blue'],
				'effective' => null,
				'conflicting' => true,
			],
			$this->resolve('conflicting'),
		);
		self::assertSame(
			[
				'own' => null,
				'inherited' => [$prefix . 'Root::agreeing() red', $prefix . 'Labelled::agreeing() red'],
				'effective' => $prefix . 'Root::agreeing() red',
				'conflicting' => false,
			],
			$this->resolve('agreeing'),
		);
	}

	public function testOnlyAnAbstractTraitMethodIsOverridden(): void
	{
		$trait = 'Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures\AbstractLabel::fromTrait() yellow';
		self::assertSame(
			['own' => null, 'inherited' => [$trait], 'effective' => $trait, 'conflicting' => false],
			$this->resolve('fromTrait'),
		);
		self::assertSame(
			['own' => null, 'inherited' => [], 'effective' => null, 'conflicting' => false],
			$this->resolve('concreteTrait'),
		);
	}

	public function testEveryReadDeclarationIsVisited(): void
	{
		$visited = [];
		InheritedTags::resolve(
			new LabelTag(),
			self::createReflectionProvider()->getClass(Leaf::class)->getNativeMethod('tagged'),
			static function (ClassReflection $class) use (&$visited): void {
				$visited[] = $class->getName();
			},
		);

		$prefix = 'Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures\\';
		self::assertSame(
			[$prefix . 'Leaf', $prefix . 'Middle', $prefix . 'Root', $prefix . 'Labelled', $prefix . 'AbstractLabel'],
			$visited,
		);
	}

}
