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

	public function testFormsDependOnNeitherLatteNorTheTracing(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Forms'))
			->shouldNotDependOn()
			->classes(...self::areas('Dic', 'Latte', 'LatteForms', 'NetteTracing', 'Tracing'))
			->because('Latte consumes form shapes, not the opposite way');
	}

	public function testLatteDependsNeitherOnTheBridgeNorOnDiNorOnComponents(): Rule
	{
		return PHPat::rule()
			->classes(Selector::inNamespace(self::ROOT . '\Latte'))
			->shouldNotDependOn()
			->classes(...self::areas('Component', 'Dic', 'LatteForms'))
			->because('the Latte and Forms bridge builds on Latte, not the opposite way');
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
