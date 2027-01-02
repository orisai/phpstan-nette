<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Toolkit;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ClassLoading\ClassLoadingRule;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_keys;
use function array_map;

/**
 * @extends RuleTestCase<ClassLoadingRule>
 */
final class ClassLoadingRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private string $directory = __DIR__;

	public function testWhatLoadsAClassOfTheProjectIsReported(): void
	{
		$loading = [
			29 => 'class_exists()',
			30 => 'interface_exists()',
			31 => 'is_a()',
			32 => 'is_subclass_of()',
			33 => 'method_exists()',
			34 => 'get_parent_class()',
			35 => 'is_callable()',
			36 => 'constant()',
			37 => 'defined()',
			38 => 'new ReflectionClass()',
			39 => 'new ReflectionMethod()',
			40 => 'A class named by an expression',
			41 => 'A class named by an expression',
			42 => 'A class named by an expression',
			43 => 'A class named by an expression',
			44 => 'ReflectionProperty::getDefaultValue()',
			45 => 'ReflectionClass::getConstants()',
			46 => 'ReflectionClass::newInstance()',
		];

		$this->analyse([__DIR__ . '/Fixtures/ClassLoading/Loads.php'], array_map(
			static fn (string $what, int $line): array => [
				$what . ' may load a class of the analysed project, ask PHPStan\'s reflection.',
				$line,
			],
			$loading,
			array_keys($loading),
		));
	}

	public function testOnlyTheDirectoryIsChecked(): void
	{
		$this->directory = __DIR__ . '/Elsewhere';
		$this->analyse([__DIR__ . '/Fixtures/ClassLoading/Loads.php'], []);
	}

	protected function getRule(): Rule
	{
		return new ClassLoadingRule($this->directory);
	}

}
