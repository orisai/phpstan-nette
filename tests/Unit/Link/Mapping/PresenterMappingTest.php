<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Mapping;

use Nette\Application\PresenterFactory;
use OriPhpstan\Nette\Link\Mapping\PresenterMapping;
use OriPhpstan\Nette\Support\Presenter\PresenterClassLookup;
use OriPhpstan\Nette\Support\Presenter\PresenterNames;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class PresenterMappingTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/** The release since which a double star stands for a directory and a class of the presenter's name. */
	private const DOUBLE_STAR = '>=3.2.3';

	/**
	 * @param array<string, string|array{string, string, string}> $mapping
	 * @param array<string, string> $classes
	 *
	 * @dataProvider provideMappings
	 */
	public function testANameAndItsClassGiveEachOther(array $mapping, array $classes, bool $doubleStar = false): void
	{
		if ($doubleStar) {
			InstalledVersionsGuard::requireNetteLine('nette/application', self::DOUBLE_STAR);
		}

		$factory = new PresenterFactory();
		$factory->setMapping($mapping);
		$presenters = self::mapping($factory);
		foreach ($classes as $name => $class) {
			self::assertSame($class, $presenters->classOf($name));
			self::assertSame($name, $presenters->nameOf($class), $class);
		}
	}

	/**
	 * @return iterable<string, array{0: array<string, string|array{string, string, string}>, 1: array<string, string>, 2?: bool}>
	 */
	public static function provideMappings(): iterable
	{
		yield 'modules by a suffix' => [
			['*' => 'App\*Module\*Presenter'],
			['Home' => 'App\HomePresenter', 'Admin:Shop:Home' => 'App\AdminModule\ShopModule\HomePresenter'],
		];

		$directories = [
			'Home' => 'App\UI\Home\HomePresenter',
			'Admin:Home' => 'App\UI\Admin\Home\HomePresenter',
			'Admin:Shop:Home' => 'App\UI\Admin\Shop\Home\HomePresenter',
			'Home:Home' => 'App\UI\Home\Home\HomePresenter',
		];

		yield 'a presenter in its directory, the mask in parts' => [['*' => ['App\UI', '*', '*\*Presenter']], $directories];

		yield 'a presenter in its directory, a double star in parts' => [
			['*' => ['App\UI', '*', '**Presenter']],
			$directories,
			true,
		];

		yield 'a presenter in its directory, a double star in a string' => [
			['*' => 'App\UI\*\**Presenter'],
			['Admin:Home' => 'App\UI\Admin\Home\HomePresenter', 'Admin:Shop:Home' => 'App\UI\Admin\Shop\Home\HomePresenter'],
			true,
		];

		yield 'a double star with the default module mask' => [
			['*' => 'App\UI\**Presenter'],
			['Home' => 'App\UI\Home\HomePresenter', 'Admin:Home' => 'App\UI\AdminModule\Home\HomePresenter'],
			true,
		];

		yield 'every class of the root namespace' => [
			['*' => ['', '*', '*\*Presenter']],
			['Home' => 'Home\HomePresenter', 'Admin:Shop:Home' => 'Admin\Shop\Home\HomePresenter'],
		];

		yield 'modules by a double star' => [
			['*' => ['App', '**', '*Presenter']],
			['Home' => 'App\HomePresenter', 'Admin:Shop:Home' => 'App\Admin\Admin\Shop\Shop\HomePresenter'],
			true,
		];

		yield 'a module of its own mask beside the others' => [
			['*' => 'App\*Module\*Presenter', 'Admin' => ['Admin', '*', '*\*Presenter']],
			[
				'Shop:Home' => 'App\ShopModule\HomePresenter',
				'Admin:Home' => 'Admin\Home\HomePresenter',
				'Admin:Shop:Home' => 'Admin\Shop\Home\HomePresenter',
			],
		];
	}

	public function testTheDefaultMappingOfTheInstalledReleaseGivesNames(): void
	{
		$presenters = self::mapping(new PresenterFactory());
		foreach (['Home', 'Admin:Home', 'Admin:Shop:Home'] as $name) {
			self::assertSame($name, $presenters->nameOf((string) $presenters->classOf($name)));
		}
	}

	public function testAClassNoNameGivesHasNone(): void
	{
		$factory = new PresenterFactory();
		$factory->setMapping(['*' => ['App', '*', '*\*Presenter'], 'One' => ['One', '*', 'OnlyPresenter']]);
		$presenters = self::mapping($factory);

		self::assertNull($presenters->nameOf('App\Home\OtherPresenter'));
		self::assertNull($presenters->nameOf('App\HomePresenter'));
		self::assertNull($presenters->nameOf('One\OnlyPresenter'));
	}

	public function testAModuleMaskNamingNoModuleGivesOnlyPresentersOutsideModules(): void
	{
		$factory = new PresenterFactory();
		$factory->setMapping(['*' => ['App', 'Modules', '*Presenter']]);
		$presenters = self::mapping($factory);

		self::assertSame('Home', $presenters->nameOf('App\HomePresenter'));
		self::assertNull($presenters->nameOf('App\Modules\HomePresenter'));
	}

	private static function mapping(PresenterFactory $factory): PresenterMapping
	{
		return new PresenterMapping(
			new PresenterNames($factory, new PresenterClassLookup(self::createReflectionProvider()), []),
		);
	}

}
