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

// The rows of design-rulings.md 2026-12-08 for component existence, the fixtures the whole scanned code, in one project
// type: a read in a class of a name its subclasses change.
/**
 * @extends RuleTestCase<JudgedRule>
 */
abstract class SubclassRowsExistenceCase extends RuleTestCase
{

	use VersionGroupGate;

	protected const NS = 'Tests\\OriPhpstan\\Nette\\Unit\\Component\\SubclassRows\\';

	abstract protected static function projectType(): string;

	/**
	 * @return list<array{0: string, 1: int, 2?: string}>
	 */
	abstract protected static function expected(): array;

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		$file = dirname(__DIR__, 3) . '/var/tests/subclass-rows-' . static::projectType() . '.neon';
		FileSystem::write($file, implode("\n", [
			'parameters:',
			"\tcustomRulesetUsed: true",
			"\tprojectType: " . static::projectType(),
			"\torisai:",
			"\t\ttrace:",
			"\t\t\ttestPaths: []",
			"\tbootstrapFiles:",
			"\t\t- '" . dirname(__DIR__, 2) . "/autoload.php'",
			"\tpaths:",
			"\t\t- '" . __DIR__ . "/SubclassRows'",
			'includes:',
			"\t- '" . dirname(__DIR__, 2) . "/extension.neon'",
			'',
		]));

		return [$file];
	}

	public function testTheReadsOfNamesASubclassChanges(): void
	{
		$files = [];
		foreach (Finder::findFiles('*.php')->in(__DIR__ . '/SubclassRows') as $file) {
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
