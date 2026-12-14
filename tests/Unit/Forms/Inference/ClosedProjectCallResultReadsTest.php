<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormShapeUnknownAccessRule;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;
use function implode;

/**
 * A read of a call's result in a closed project: the form the traced body returns, as in an open one.
 *
 * @extends RuleTestCase<FormShapeUnknownAccessRule>
 */
final class ClosedProjectCallResultReadsTest extends RuleTestCase
{

	use VersionGroupGate;

	public function testAReadOfACallsResultIsTheFormItsTracedBodyReturns(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/CallResultReads.php', __DIR__ . '/Fixtures/Rule/CallResultReadsFactory.php'],
			[
				["Form component 'nope' does not exist.", 27],
				["Form component 'nope' does not exist.", 29],
				["Form component 'nope' does not exist.", 31],
				["Form component 'nope' does not exist.", 33],
				[
					"Form component 'm' may not exist.",
					35,
					'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.',
				],
				[
					"Form component 'nope' may not exist.",
					36,
					'The form shape is open. Form shape opened by: unresolved_origin. Check it with isset() or getComponent($name, false) first.',
				],
				["Form component 'nope' does not exist.", 40],
			],
		);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		$file = dirname(__DIR__, 4) . '/var/tests/closed-project-call-result-reads.neon';
		FileSystem::write($file, implode("\n", [
			'parameters:',
			"\tcustomRulesetUsed: true",
			"\tprojectType: closed",
			"\tbootstrapFiles:",
			"\t\t- '" . dirname(__DIR__, 3) . "/autoload.php'",
			"\tpaths:",
			"\t\t- '" . __DIR__ . "/Fixtures/Rule/CallResultReads.php'",
			"\t\t- '" . __DIR__ . "/Fixtures/Rule/CallResultReadsFactory.php'",
			'includes:',
			"\t- '" . dirname(__DIR__, 3) . "/extension.neon'",
			'',
		]));

		return [$file];
	}

	protected function getRule(): Rule
	{
		return new FormShapeUnknownAccessRule(
			TestGuard::of(self::getContainer()),
			true,
			self::getContainer()->getByType(ContainerModel::class),
			self::getContainer()->getByType(ReflectionProvider::class),
			self::getContainer()->getService('orisai.nette.component.childExistence'),
			self::getContainer()->getService('orisai.nette.forms.tracedShapes'),
			self::getContainer()->getService('orisai.nette.forms.scopedBodies'),
		);
	}

}
