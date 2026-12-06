<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\ClosedProject;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Nette\Component\UnattachedParentAccessRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function dirname;
use function implode;
use function sort;

// The attachment rule over the fixture project of docs/internals/closed-project-combinations.md in one combination of
// projectType and orisai.trace.countTestDoubles.
/**
 * @extends RuleTestCase<UnattachedParentAccessRule>
 */
abstract class ClosedProjectCombinationCase extends RuleTestCase
{

	use VersionGroupGate;

	protected const NS = 'Tests\\OriPhpstan\\Nette\\Unit\\ClosedProject\\App\\';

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
		$file = dirname(__DIR__, 3) . '/var/tests/closed-project-' . $name . '.neon';
		$tests = __DIR__ . '/Tests';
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
			"\t\t- '" . __DIR__ . "/App'",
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
	protected static function certain(string $tip = ''): array
	{
		return [
			'getForm() always throws Nette\\InvalidStateException here.',
			18,
			'The component is not attached to a parent here. Attach the component first — $container[\'name\'] = $component —'
			. ' or use getForm(false), which answers null instead of throwing.' . $tip,
		];
	}

	/**
	 * @return array{string, int, string}
	 */
	protected static function possible(): array
	{
		return [
			'getForm() may throw Nette\\InvalidStateException here.',
			18,
			'The component is not attached to a parent on some path reaching the call: it is handed to or reachable by code'
			. ' the analysis does not read. Attach the component first — $container[\'name\'] = $component — or use'
			. ' getForm(false), which answers null instead of throwing.',
		];
	}

	protected static function closedTip(string $class, bool $uncounted = false): string
	{
		return ' Closed project: no subclass of ' . self::NS . $class . ' overrides prepare().'
			. ($uncounted ? ' Its test doubles are not counted.' : '');
	}

	public function testTheFindingsOfTheFixtureProject(): void
	{
		$files = [];
		foreach (['App', 'Tests'] as $directory) {
			foreach (Finder::findFiles('*.php')->in(__DIR__ . '/' . $directory) as $file) {
				$files[] = (string) $file;
			}
		}

		sort($files);
		$this->analyse($files, static::expected());
	}

	protected function getRule(): Rule
	{
		$tracer = self::getContainer()->getService('orisai.nette.component.attachmentTracer');
		assert($tracer instanceof AttachmentTracer);

		return new UnattachedParentAccessRule(TestGuard::of(self::getContainer()), $tracer, true);
	}

}
