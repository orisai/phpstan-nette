<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link;

use Nette\DI\Container;
use OriPhpstan\Nette\Link\Target\ParameterReads;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures\AssignedActionPresenter;
use Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures\DecidedActionPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\ContainerReadingPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\DelegatingPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\HelperActionPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\LeakingDelegatingPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\OneFilePresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\OpaqueDelegatingPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Passed;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\PropertyActionPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\StateActionPresenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\StateReadingPresenter;
use function array_unique;
use function array_values;
use function realpath;
use function sort;

final class ParameterReadsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const FILE = __DIR__ . '/Fixtures/OneFilePresenter.php';

	public function testTheReadsOfAParentDeclaredInTheSameFileCount(): void
	{
		$reads = new ParameterReads(self::getParser(), self::createReflectionProvider());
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
		yield 'a read of a class the presenter passes itself to' => [HelperActionPresenter::class, true];
		yield 'a condition the trace decides' => [DecidedActionPresenter::class, false];
		yield 'a comparison assigned to a local' => [AssignedActionPresenter::class, true];
	}

	/**
	 * @param class-string $className
	 *
	 * @dataProvider provideActionReads
	 */
	public function testTheActionIsReadByName(string $className, bool $reads): void
	{
		$class = self::createReflectionProvider()->getClass($className);

		self::assertSame(
			$reads,
			(new ParameterReads(self::getParser(), self::createReflectionProvider()))->readsAction($class)[0],
		);
	}

	public function testTheReadsOfTheCalleesThePresenterIsPassedToAreReadsAndTheirFilesAreTracked(): void
	{
		$reads = new ParameterReads(self::getParser(), self::createReflectionProvider());
		$class = self::createReflectionProvider()->getClass(DelegatingPresenter::class);
		[$names, $files] = $reads->of($class);

		self::assertSame(['byHelper', 'byStatic', 'deep', 'held'], self::sorted($names ?? []));
		self::assertContains(realpath(__DIR__ . '/Fixtures/ParameterHelper.php'), $files);
		self::assertContains(realpath(__DIR__ . '/Fixtures/ParameterHolder.php'), $files);
		self::assertNull($reads->of(self::createReflectionProvider()->getClass(OpaqueDelegatingPresenter::class))[0]);
		self::assertNull($reads->of(self::createReflectionProvider()->getClass(LeakingDelegatingPresenter::class))[0]);
	}

	/**
	 * @param list<string> $names
	 * @return list<string>
	 */
	private static function sorted(array $names): array
	{
		sort($names);

		return $names;
	}

	public function testTheCalleesAreFollowedByTheirDeclarations(): void
	{
		require_once __DIR__ . '/Fixtures/Passed/functions.php';
		$reads = new ParameterReads(self::getParser(), self::createReflectionProvider());
		[$names, $files] = $reads->of(self::createReflectionProvider()->getClass(Passed\FollowingPresenter::class));

		self::assertSame(
			['fromParent', 'fromRequest', 'fromTrait', 'function', 'held', 'named', 'own', 'read'],
			self::sorted(array_values(array_unique($names ?? []))),
		);
		self::assertContains(realpath(__DIR__ . '/Fixtures/Passed/functions.php'), $files);
		self::assertContains(realpath(__DIR__ . '/Fixtures/Passed/PassedReadsTrait.php'), $files);
		self::assertSame(
			[[], [realpath(__DIR__ . '/Fixtures/Passed/AbstractFollowingPresenter.php')]],
			$reads->of(self::createReflectionProvider()->getClass(Passed\AbstractFollowingPresenter::class)),
		);
	}

	/**
	 * @return iterable<string, array{class-string}>
	 */
	public static function provideUnfollowedCallees(): iterable
	{
		yield 'an untyped receiver' => [Passed\UntypedPresenter::class];
		yield 'a variadic parameter' => [Passed\VariadicPresenter::class];
		yield 'an argument no parameter takes' => [Passed\ExtraArgumentPresenter::class];
		yield 'a method of a name not known called on it' => [Passed\DynamicMethodPresenter::class];
		yield 'a name not known read' => [Passed\DynamicNamePresenter::class];
		yield 'its request held in a local' => [Passed\RequestAliasPresenter::class];
		yield 'put into an array' => [Passed\ListedPresenter::class];
		yield 'assigned to a property of another object' => [Passed\AssignedPresenter::class];
		yield 'unpacked into a call' => [Passed\UnpackedPresenter::class];
		yield 'held in a public property' => [Passed\PublicHolderPresenter::class];
		yield 'an abstract method' => [Passed\AbstractCalleePresenter::class];
		yield 'a function of PHP taking a callback' => [Passed\BuiltinCallbackPresenter::class];
		yield 'a method of Nette taking callbacks' => [Passed\NetteCallbackPresenter::class];
		yield 'a method the class does not declare' => [Passed\MissingMethodPresenter::class];
		yield 'a function of a name not known' => [Passed\DynamicFunctionPresenter::class];
		yield 'a function that does not exist' => [Passed\MissingFunctionPresenter::class];
		yield 'a property of no native type' => [Passed\UntypedPropertyPresenter::class];
		yield 'a property the class does not declare' => [Passed\MissingPropertyPresenter::class];
		yield 'a receiver no declaration types' => [Passed\ExpressionReceiverPresenter::class];
		yield 'a class of a name not known' => [Passed\DynamicClassPresenter::class];
		yield 'a named argument no parameter takes' => [Passed\NamedMissingPresenter::class];
		yield 'a class that does not exist' => [Passed\MissingClassPresenter::class];
		yield 'a property a parent declares' => [Passed\InheritedPropertyPresenter::class];
		yield 'a method the receiver\'s class does not declare' => [Passed\MissingReceiverMethodPresenter::class];
		yield 'a method Nette does not declare' => [Passed\MagicNetteMethodPresenter::class];
	}

	/**
	 * @param class-string $className
	 *
	 * @dataProvider provideUnfollowedCallees
	 */
	public function testACalleeThatCannotBeFollowedLeavesTheReadsOpen(string $className): void
	{
		$reads = new ParameterReads(self::getParser(), self::createReflectionProvider());

		self::assertNull($reads->of(self::createReflectionProvider()->getClass($className))[0]);
	}

	public function testAReceiverTypedAsNoComponentNorRequestIsNoReadAndItsClassFileIsTracked(): void
	{
		$reads = new ParameterReads(self::getParser(), self::createReflectionProvider());
		$provider = self::createReflectionProvider();
		$class = $provider->getClass(ContainerReadingPresenter::class);
		$container = $provider->getClass(Container::class)->getFileName();

		self::assertSame(
			[['fromPresenter'], [realpath(__DIR__ . '/Fixtures/ContainerReadingPresenter.php'), $container]],
			$reads->of($class),
		);
	}

}
