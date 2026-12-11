<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use OriPhpstan\Nette\Component\ComponentAddsJudgementRule;
use OriPhpstan\Nette\Component\ComponentExistenceRule;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\JudgedRule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function dirname;
use function implode;
use function sort;
use function ucfirst;

// A read of a name only a test double could define, in one combination of projectType and
// orisai.trace.countTestDoubles: a counted double is evidence of a subclass in both project types, a hand-written one
// declaring the factory a reason in a closed project, a generated one never (it declares no createComponent<Name>() of
// its own); an open project reads a concrete class strictly (design-rulings.md 2026-12-08).
/**
 * @extends RuleTestCase<JudgedRule>
 */
abstract class DoubleExistenceCase extends RuleTestCase
{

	use VersionGroupGate;

	protected const NS = 'Tests\\OriPhpstan\\Nette\\Unit\\Component\\DoubleExistence\\';

	abstract protected static function projectType(): string;

	abstract protected static function countsTestDoubles(): bool;

	/**
	 * @return list<array{0: string, 1: int, 2?: string}>
	 */
	abstract protected static function expected(): array;

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		$name = static::projectType() . '-' . (static::countsTestDoubles() ? 'counted' : 'uncounted');
		$file = dirname(__DIR__, 3) . '/var/tests/double-existence-' . $name . '.neon';
		$tests = __DIR__ . '/DoubleExistence/Tests';
		FileSystem::write($file, implode("\n", [
			'parameters:',
			"\tcustomRulesetUsed: true",
			"\tprojectType: " . static::projectType(),
			"\torisai:",
			"\t\ttrace:",
			"\t\t\tcountTestDoubles: " . (static::countsTestDoubles() ? 'true' : 'false'),
			"\t\t\ttestPaths:",
			"\t\t\t\t- '" . $tests . "'",
			"\tbootstrapFiles:",
			"\t\t- '" . dirname(__DIR__, 2) . "/autoload.php'",
			"\tpaths:",
			"\t\t- '" . __DIR__ . "/DoubleExistence/App'",
			"\t\t- '" . $tests . "'",
			'includes:',
			"\t- '" . dirname(__DIR__, 2) . "/extension.neon'",
			'',
		]));

		return [$file];
	}

	/**
	 * @return array{string, int, string}
	 */
	protected static function missing(string $class, string $name, int $line, string $closed = ''): array
	{
		$class = self::NS . 'App\\' . $class;
		$factory = 'createComponent' . ucfirst($name);

		return [
			"Component '$name' does not exist on $class.",
			$line,
			"No path holds it here, and $class declares no $factory()." . ($closed === '' ? '' : ' Closed project: ' . $closed),
		];
	}

	public function testTheReadsOfNamesOnlyADoubleDefines(): void
	{
		$files = [];
		foreach (Finder::findFiles('*.php')->from(__DIR__ . '/DoubleExistence') as $file) {
			$files[] = (string) $file;
		}

		sort($files);
		$this->analyse($files, static::expected());
	}

	protected function getRule(): Rule
	{
		$tracer = self::getContainer()->getService('orisai.nette.component.attachmentTracer');
		assert($tracer instanceof AttachmentTracer);
		$children = self::getContainer()->getService('orisai.nette.component.children');
		assert($children instanceof ComponentChildren);
		$existence = self::getContainer()->getService('orisai.nette.component.childExistence');
		assert($existence instanceof ChildExistence);

		return new JudgedRule(
			new ComponentExistenceRule(
				TestGuard::of(self::getContainer()),
				$tracer,
				$children,
				self::getContainer()->getByType(ReflectionProvider::class),
				$existence,
				true,
			),
			self::getContainer()->getByType(ComponentAddsJudgementRule::class),
		);
	}

}
