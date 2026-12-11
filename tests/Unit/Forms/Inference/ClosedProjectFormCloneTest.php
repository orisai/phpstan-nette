<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use Nette\Application\UI\Form as UiForm;
use Nette\NotImplementedException;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Component\Tree\ClonedChildren;
use OriPhpstan\Nette\Component\Tree\ComponentArgumentCollector;
use OriPhpstan\Nette\Component\Tree\ComponentRemovalCollector;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormCloneRule;
use OriPhpstan\Nette\Forms\Rule\TypedCloneJudgementRule;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\JudgedRule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedClone\BaseHolding;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedClone\LoneHolding;
use function assert;
use function dirname;
use function implode;
use function sprintf;

// The clone of a value of a class a closed project reads as constructed as written: the certain finding states the
// assumption it rests on.
/**
 * @extends RuleTestCase<JudgedRule>
 */
final class ClosedProjectFormCloneTest extends RuleTestCase
{

	use VersionGroupGate;

	public function testTheCloneOfAValueOfANonFinalClassStatesTheClosedProject(): void
	{
		$this->analyse(
			[
				__DIR__ . '/Fixtures/ClosedClone/LoneHolding.php',
				__DIR__ . '/Fixtures/ClosedClone/BaseHolding.php',
				__DIR__ . '/Fixtures/ClosedClone/ChildHolding.php',
				__DIR__ . '/Fixtures/ClosedClone/Cloning.php',
			],
			[
				[
					self::certain(LoneHolding::class),
					10,
					self::constructed(
						LoneHolding::class,
					) . ' Closed project: no class extends ' . LoneHolding::class . '.',
				],
				[
					self::certain(BaseHolding::class),
					15,
					self::constructed(BaseHolding::class) . ' Closed project: every subclass of ' . BaseHolding::class
						. ' runs its constructor.',
				],
			],
		);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		$file = dirname(__DIR__, 4) . '/var/tests/closed-project-form-clone.neon';
		FileSystem::write($file, implode("\n", [
			'parameters:',
			"\tcustomRulesetUsed: true",
			"\tprojectType: closed",
			"\tbootstrapFiles:",
			"\t\t- '" . dirname(__DIR__, 3) . "/autoload.php'",
			"\tpaths:",
			"\t\t- '" . __DIR__ . "/Fixtures/ClosedClone'",
			'includes:',
			"\t- '" . dirname(__DIR__, 3) . "/extension.neon'",
			'',
		]));

		return [$file];
	}

	protected function getRule(): Rule
	{
		$parser = self::getContainer()->getService('formShapeRecordingParser');
		assert($parser instanceof Parser);
		$clonedChildren = self::getContainer()->getService('orisai.nette.component.clonedChildren');
		assert($clonedChildren instanceof ClonedChildren);

		return new JudgedRule(
			new FormCloneRule(
				TestGuard::of(self::getContainer()),
				true,
				self::getContainer()->getByType(ContainerModel::class),
				$parser,
				self::getContainer()->getByType(FormShapeCache::class),
				self::getContainer()->getByType(ReflectionProvider::class),
				$clonedChildren,
			),
			new TypedCloneJudgementRule(),
		);
	}

	protected function getCollectors(): array
	{
		return [
			self::getContainer()->getByType(ComponentRemovalCollector::class),
			self::getContainer()->getByType(ComponentArgumentCollector::class),
		];
	}

	private static function certain(string $class): string
	{
		return sprintf(
			'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
			$class,
			NotImplementedException::class,
		);
	}

	private static function constructed(string $class): string
	{
		return sprintf(
			'A component-model container clones its attached children, and %s is attached on every path by the constructor of the final %s, and no analysed code may remove it; assumes code outside the analysed files, reflection and eval() neither remove it nor create the object without its constructor.',
			UiForm::class,
			$class,
		);
	}

}
