<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Architecture;

use PHPat\Selector\Selector;
use PHPat\Selector\SelectorInterface;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

final class LayeringTest
{

	private const ROOT = 'OriPhpstan\Nette';

	public function testTheTracingCoreDependsOnlyOnItselfPhpstanAndPhpParser(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Tracing'))
			->canOnlyDependOn()
			->classes(
				Selector::inNamespace(self::ROOT . '\Tracing'),
				Selector::inNamespace('PHPStan'),
				Selector::inNamespace('PhpParser'),
				Selector::classname('~^[^\\\\]+$~', true),
			)
			->because('the tracing core is framework-neutral: framework support extends it, never the opposite way');
	}

	public function testTheNetteTracingDependsOnNoArea(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\NetteTracing'))
			->shouldNotDependOn()
			->classes(...self::areas('Latte', 'LatteForms', 'Forms', 'Component', 'Dic', 'Configuration', 'Support'))
			->because('the Nette tracing extends the core for nette/application only');
	}

	public function testSupportDependsOnNoArea(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Support'))
			->shouldNotDependOn()
			->classes(...self::areas(
				'Component',
				'Configuration',
				'Dic',
				'Forms',
				'Latte',
				'LatteForms',
				'NetteTracing',
				'Tracing',
			))
			->because('support code is shared by every area');
	}

	public function testDicDependsOnNoOtherFeature(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Dic'))
			->shouldNotDependOn()
			->classes(...self::areas('Component', 'Forms', 'Latte', 'LatteForms', 'NetteTracing', 'Tracing'))
			->because('the DI analysis stands alone');
	}

	public function testFormsDependNeitherOnLatteNorOnTheBridgeNorOnTheTracing(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Forms'))
			->shouldNotDependOn()
			->classes(...self::areas('Dic', 'Latte', 'LatteForms', 'NetteTracing', 'Tracing'))
			->because('forms build on components and are independent of Latte; the bridge builds on both');
	}

	public function testComponentsDependOnNoOtherFeature(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Component'))
			->shouldNotDependOn()
			->classes(...self::areas('Dic', 'Forms', 'Latte', 'LatteForms', 'NetteTracing', 'Tracing'))
			->because('forms are built on components, never the opposite way');
	}

	public function testLatteDependsNeitherOnFormsNorOnTheBridgeNorOnDi(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Latte'))
			->shouldNotDependOn()
			->classes(...self::areas('Dic', 'Forms', 'LatteForms'))
			->because('Latte and forms are independent of each other, the bridge builds on both');
	}

	public function testLatteUsesOnlyTheSharedShapeOfComponents(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Latte'))
			->shouldNotDependOn()
			->classes(...self::areas('Component'))
			->excluding(Selector::inNamespace(self::ROOT . '\Component\Shape'))
			->because('Latte shares only the presence certainty and the component path syntax with components');
	}

	public function testTheConfigurationBaseKnowsNoArea(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Configuration'))
			->shouldNotDependOn()
			->classes(...self::areas(
				'Component',
				'Dic',
				'Forms',
				'Latte',
				'LatteForms',
				'NetteTracing',
				'Support',
				'Tracing',
			))
			->because('each area contributes its own configuration checks to the base');
	}

	public function testTheLibraryNeverDependsOnItsTests(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT))
			->shouldNotDependOn()
			->classes(Selector::inNamespace('Tests\OriPhpstan\Nette'))
			->because('tests are not shipped');
	}

	/**
	 * @return list<SelectorInterface>
	 */
	private static function areas(string ...$areas): array
	{
		$selectors = [];
		foreach ($areas as $area) {
			$selectors[] = Selector::inNamespace(self::ROOT . '\\' . $area);
		}

		return $selectors;
	}

}
