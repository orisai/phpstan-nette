<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Declarations;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Declarations\ClassNameScope;
use OriPhpstan\Nette\Latte\Declarations\PhpDocTypeQualifier;
use OriPhpstan\Nette\Latte\Declarations\PropertyTypeResolver;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;
use ReflectionProperty;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\NameScope\Imported\ImportedOption;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\NameScope\Pseudo\Number;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\NameScope\Pseudo\PlainExtendsHolder;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\NameScope\Pseudo\PseudoTypeHolder;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\NameScope\SiblingOption;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\TemplateBinding\BoundTemplateBase;
use function chmod;
use function function_exists;
use function posix_geteuid;
use function uniqid;
use const DIRECTORY_SEPARATOR;

/**
 * PHPStan's type keywords and a recursive type's binder and references stay unqualified where a type is qualified for a
 * template.
 */
final class ClassNameScopeTest extends BaseTestCase
{

	public static function setUpBeforeClass(): void
	{
		PHPStanTestCase::getContainer();
	}

	public function testRecursiveTypeKeywordsAreNoClasses(): void
	{
		$scope = ClassNameScope::global();

		self::assertSame('__recursive', $scope->resolveTypeName('__recursive'));
		self::assertSame('__recursion', $scope->resolveTypeName('__recursion'));
		self::assertSame('__Recursive', $scope->resolveTypeName('__Recursive'));
		self::assertSame(
			'__recursive<array{title: string, children: list<__recursion>}>',
			PhpDocTypeQualifier::qualify('__recursive<array{title: string, children: list<__recursion>}>', $scope),
		);
		self::assertSame(
			'__recursive<list<__recursive<array{up: __recursion<2>, item: \Item}>>>',
			PhpDocTypeQualifier::qualify(
				'__recursive<list<__recursive<array{up: __recursion<2>, item: Item}>>>',
				$scope,
			),
		);
	}

	public function testPseudoTypesAreClassesOnlyWhereAClassOfThatNameIsInScope(): void
	{
		self::assertSame(
			'\\ArrayObject<int, \\' . ImportedOption::class . '|\\' . SiblingOption::class . '>|\\' . Number::class
			. '|empty',
			PropertyTypeResolver::resolve(new ReflectionProperty(PseudoTypeHolder::class, 'value')),
		);
		self::assertSame('scalar', ClassNameScope::global()->resolveTypeName('scalar'));
	}

	public function testParentOfAClassWithoutOneStaysAsWritten(): void
	{
		$scope = ClassNameScope::forProperty(new ReflectionProperty(PseudoTypeHolder::class, 'value'));

		self::assertSame('parent', $scope->resolveClassName('parent'));
	}

	public function testAnExtendsTagWithoutArgumentsBindsNothing(): void
	{
		self::assertSame(
			'mixed|null',
			PropertyTypeResolver::resolve(
				new ReflectionProperty(BoundTemplateBase::class, 'item'),
				new ReflectionClass(PlainExtendsHolder::class),
			),
		);
	}

	public function testAClassWithoutAReadableSourceResolvesInItsOwnNamespace(): void
	{
		$internal = ClassNameScope::forProperty(new ReflectionProperty(ReflectionClass::class, 'name'));
		self::assertSame('\\Option', $internal->resolveClassName('Option'));

		if (DIRECTORY_SEPARATOR === '\\' || (function_exists('posix_geteuid') && posix_geteuid() === 0)) {
			self::markTestSkipped('Needs a filesystem that can deny a file to this user.');
		}

		$directory = TempDirectory::inProject('class-name-scope');
		$namespace = 'ScratchScope' . uniqid();
		$file = $directory . '/Holder.php';
		FileSystem::write(
			$file,
			"<?php declare(strict_types = 1);\n\nnamespace $namespace;\n\nuse Other\\Option;\n\n"
			. "final class Holder\n{\n\n\tpublic \$value;\n\n}\n",
		);
		require_once $file;
		/** @var class-string $holder */
		$holder = $namespace . '\\Holder';
		chmod($file, 0000);
		try {
			$scope = @ClassNameScope::forProperty(new ReflectionProperty($holder, 'value'));
		} finally {
			chmod($file, 0644);
			FileSystem::delete($directory);
		}

		self::assertSame('\\' . $namespace . '\\Option', $scope->resolveClassName('Option'));
	}

	public function testAnUnparsableTypeIsKeptAsWritten(): void
	{
		self::assertSame('array<', PhpDocTypeQualifier::qualify('array<', ClassNameScope::global()));
	}

}
