<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Declarations;

use OriPhpstan\Nette\Latte\Declarations\PropertyTypeResolver;
use OriPhpstan\Nette\Support\ReflectedClasses;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\DeclaredSurfaceFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\NameScope\Base\BaseOnly;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\NameScope\Imported\ImportedOption;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\NameScope\NameScopeTemplate;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\NameScope\SiblingOption;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\NameScope\Traits\TraitOnly;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\Prefixed\PrefixedBase;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\Prefixed\PrefixedLeaf;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\TemplateBinding\BoundControlBase;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\TemplateBinding\Leaf\BoundTemplateLeaf;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\TemplateBinding\Leaf\LeafControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\TemplateBinding\UnboundTemplateLeaf;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\TemplateParamPropertyFixture;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\TemplateParamPropertyFixtureBound;
use Tests\OriPhpstan\Nette\Unit\Latte\Fixtures\Support\FixtureTemplate;
use function ksort;

final class PropertyTypeResolverTest extends BaseTestCase
{

	public static function setUpBeforeClass(): void
	{
		PHPStanTestCase::getContainer();
	}

	/**
	 * A property typed by a template parameter nothing binds resolves to the parameter's bound, never to a class named
	 * after the letter.
	 */
	public function testUnboundTemplateParameterPropertyResolvesToItsBound(): void
	{
		$reflection = new ReflectionClass(TemplateParamPropertyFixture::class);

		self::assertSame(
			'\\' . TemplateParamPropertyFixtureBound::class,
			PropertyTypeResolver::resolve($reflection->getProperty('control')),
		);
	}

	public function testTemplateParametersResolveThroughTheExtendsChainOfTheReadClass(): void
	{
		$leaf = '\\' . LeafControl::class;

		self::assertSame(
			[
				'control' => $leaf,
				'controls' => "list<$leaf>",
				'item' => 'string|null',
			],
			PropertyTypeResolver::resolveAllPublic(self::reflection(BoundTemplateLeaf::class)),
		);
	}

	public function testTemplateParametersNoExtendsBindResolveToTheirBounds(): void
	{
		$bound = '\\' . BoundControlBase::class;

		self::assertSame(
			[
				'control' => $bound,
				'controls' => "list<$bound>",
				'item' => 'mixed|null',
			],
			PropertyTypeResolver::resolveAllPublic(self::reflection(UnboundTemplateLeaf::class)),
		);
	}

	public function testThePrefixedTagsOverrideThePlainOnes(): void
	{
		$own = [
			'prefixed' => 'list<int>',
			'overridden' => 'list<int>',
			'phan' => 'list<bool>',
		];

		self::assertSame(
			$own + ['bound' => '\\ArrayObject', 'either' => '\\ArrayObject|\\stdClass'],
			PropertyTypeResolver::resolveAllPublic(self::reflection(PrefixedBase::class)),
		);
		self::assertSame(
			$own + ['bound' => '\\ArrayIterator', 'either' => '\\ArrayIterator|\\stdClass'],
			PropertyTypeResolver::resolveAllPublic(self::reflection(PrefixedLeaf::class)),
		);
	}

	public function testNonTemplateParameterPropertyIsUnaffected(): void
	{
		$reflection = new ReflectionClass(TemplateParamPropertyFixture::class);

		self::assertSame('string', PropertyTypeResolver::resolve($reflection->getProperty('title')));
	}

	public function testDocblockVarTypeStillResolvesWhenClassHasNoTemplateTag(): void
	{
		$reflection = new ReflectionClass(FixtureTemplate::class);

		self::assertSame('array<string>', PropertyTypeResolver::resolve($reflection->getProperty('tags')));
	}

	/**
	 * A typed property without a default is a declared parameter like a defaulted one, inherited ones included; only
	 * visibility filters.
	 */
	public function testDeclaredSurfaceKeepsTypedPropertiesWithNoDefaultAndDropsOnlyNonPublicOnes(): void
	{
		self::assertSame(
			[
				'inheritedNoDefault' => 'bool',
				'typedNoDefault' => 'int',
				'defaulted' => 'string',
				'docblockTyped' => 'string',
			],
			PropertyTypeResolver::resolveAllPublic(self::reflection(DeclaredSurfaceFixture::class)),
		);
	}

	/**
	 * A docblock type arrives qualified against the file declaring the property: the template class's own, a parent's
	 * or a trait's.
	 */
	public function testDocblockTypesResolveAgainstTheDeclaringFilesNameScope(): void
	{
		$sibling = '\\' . SiblingOption::class;
		$imported = '\\' . ImportedOption::class;
		$template = '\\' . NameScopeTemplate::class;
		$expected = [
			'siblings' => "list<$sibling>",
			'imported' => "array<int, $imported>",
			'nested' => "array<string, list<$imported>>",
			'shape' => "array{first: $sibling, second?: $imported|null, $template::ModeA: int}",
			'nullableUnion' => "$sibling|null",
			'nullable' => "?$imported",
			'mode' => "$template::Mode*",
			'selfMode' => "$template::Mode*",
			'partiallyQualified' => $imported,
			'fullyQualified' => $sibling,
			'range' => 'int<0, max>',
			'keyword' => 'non-empty-string',
			'templated' => 'list<mixed>',
			'classString' => "class-string<$sibling>",
			'described' => "array<int, $sibling>",
			'native' => SiblingOption::class . '|null',
			'fromTrait' => 'list<\\' . TraitOnly::class . '>',
			'inherited' => "list<$imported>",
			'inheritedSibling' => '\\' . BaseOnly::class . '|null',
		];
		$actual = PropertyTypeResolver::resolveAllPublic(self::reflection(NameScopeTemplate::class));
		ksort($expected);
		ksort($actual);

		self::assertSame($expected, $actual);
	}

	/**
	 * @return ReflectionClass<covariant object>
	 */
	private static function reflection(string $class): ReflectionClass
	{
		$reflection = ReflectedClasses::find($class);
		self::assertNotNull($reflection);

		return $reflection->getNativeReflection();
	}

}
