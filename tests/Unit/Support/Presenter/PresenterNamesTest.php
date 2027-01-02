<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support\Presenter;

use Nette\Application\IPresenterFactory;
use Nette\Application\PresenterFactory;
use OriPhpstan\Nette\Support\Presenter\PresenterClassLookup;
use OriPhpstan\Nette\Support\Presenter\PresenterNames;
use OriPhpstan\Nette\Support\Presenter\PresenterNaming;
use OriPhpstan\Nette\Support\Presenter\UnknownPresenterClass;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Doubles\Support\Presenter\ClassNamingPresenterFactory;
use Tests\OriPhpstan\Nette\Doubles\Support\Presenter\InvertingNettePresenterFactory;
use Tests\OriPhpstan\Nette\Doubles\Support\Presenter\ListedPresenterFactory;
use Tests\OriPhpstan\Nette\Doubles\Support\Presenter\ListedPresenterNaming;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Support\Presenter\Fixtures\Admin\DetailPage;
use Tests\OriPhpstan\Nette\Unit\Support\Presenter\Fixtures\HiddenPage;
use Tests\OriPhpstan\Nette\Unit\Support\Presenter\Fixtures\HomePage;
use Tests\OriPhpstan\Nette\Unit\Support\Presenter\Fixtures\ListedPresenter;
use function class_exists;
use function count;
use function spl_autoload_functions;

final class PresenterNamesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const FIXTURES = __NAMESPACE__ . '\Fixtures\\';

	public function testAFactoryNamingItsClassesIsAskedBothWaysWithoutLoadingThePresenter(): void
	{
		$autoloaders = count(spl_autoload_functions());
		$names = self::names(new ClassNamingPresenterFactory(self::FIXTURES));

		self::assertSame(DetailPage::class, $names->classOf('Admin:Detail'));
		self::assertSame('Admin:Detail', $names->nameOf(DetailPage::class));
		self::assertSame('Home', $names->nameOf('\\' . HomePage::class));
		self::assertSame(HiddenPage::class, $names->classOf('Hidden'));
		self::assertSame(self::FIXTURES . 'MissingPage', $names->classOf('Missing'));
		self::assertFalse(class_exists(DetailPage::class, false));
		self::assertFalse(class_exists(HomePage::class, false));
		self::assertCount($autoloaders, spl_autoload_functions());
	}

	public function testAClassIsANameOnlyWhereTheFactoryTakesIt(): void
	{
		$names = self::names(new ClassNamingPresenterFactory(self::FIXTURES));
		self::assertSame(ListedPresenter::class, $names->classOf(ListedPresenter::class));
		self::assertSame(ListedPresenter::class, $names->nameOf(ListedPresenter::class));

		$nette = self::names(new PresenterFactory());
		self::assertNull($nette->classOf(ListedPresenter::class));
		self::assertNull($nette->nameOf(ListedPresenter::class));
	}

	public function testAFactoryWithoutAnInverseIsNamedByTheProject(): void
	{
		$factory = new ListedPresenterFactory(['Listed' => ListedPresenter::class]);
		self::assertSame(ListedPresenter::class, self::names($factory)->classOf('Listed'));
		self::assertNull(self::names($factory)->nameOf(ListedPresenter::class));

		$names = self::names($factory, [new ListedPresenterNaming()]);
		self::assertSame('Listed', $names->nameOf(ListedPresenter::class));
		self::assertNull($names->nameOf(ListedPresenterNaming::WRONGLY_NAMED));
		self::assertNull($names->classOf('Unlisted'));
	}

	public function testAFailingFactoryGivesNoClass(): void
	{
		$names = self::names(new ListedPresenterFactory([]));

		$this->expectException(UnknownPresenterClass::class);
		$this->expectExceptionMessage('The list is not loaded.');
		$names->classOf('Broken');
	}

	public function testANetteFactoryWithItsOwnInverseIsAskedFirst(): void
	{
		$factory = new InvertingNettePresenterFactory();
		$factory->setMapping(['*' => 'App\*Module\*Presenter']);
		$names = self::names($factory);

		self::assertSame('App\Pages\Start', $names->classOf('Landing'));
		self::assertSame('Landing', $names->nameOf('App\Pages\Start'));
		self::assertSame('Admin:Home', $names->nameOf('App\AdminModule\HomePresenter'));
		self::assertNull($names->nameOf('App\Pages\Other'));
	}

	/**
	 * @param list<PresenterNaming> $namings
	 */
	private static function names(IPresenterFactory $factory, array $namings = []): PresenterNames
	{
		return new PresenterNames($factory, new PresenterClassLookup(self::createReflectionProvider()), $namings);
	}

}
