<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use Nette\Application\UI\Form as UiForm;
use Nette\NotImplementedException;
use OriPhpstan\Nette\Component\Adds\TypedAddsCollector;
use OriPhpstan\Nette\Component\Adds\TypedAddsSiteCollector;
use OriPhpstan\Nette\Component\ComponentAddsJudgementRule;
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
use Tests\OriPhpstan\Nette\Toolkit\JudgedRule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedAbstract;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedOverridden;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames\ClosedPlain;
use function array_map;
use function assert;
use function glob;
use function implode;
use function sprintf;

/**
 * @extends InferenceRuleTest<JudgedRule>
 */
final class InferenceFormCloneClosedRuleTest extends InferenceRuleTest
{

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
			self::getContainer()->getByType(ComponentAddsJudgementRule::class),
		);
	}

	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-clone-closed.neon'];
	}

	protected function getCollectors(): array
	{
		return [
			self::getContainer()->getByType(ComponentRemovalCollector::class),
			self::getContainer()->getByType(ComponentArgumentCollector::class),
			self::getContainer()->getByType(TypedAddsCollector::class),
			self::getContainer()->getByType(TypedAddsSiteCollector::class),
		];
	}

	public function testAPresenceCheckOnThisInAClosedProjectReadsTheSubclasses(): void
	{
		$files = glob(__DIR__ . '/Fixtures/ClosedCheckedNames/*.php');
		assert($files !== false);
		$this->analyse($files, [
			[self::possible(ClosedAbstract::class), 14, self::mayHold()],
			[self::possible(ClosedOverridden::class), 14, self::mayHold()],
			[
				self::certain(ClosedPlain::class),
				14,
				self::onlyFormsUnder('form') . sprintf(
					' Closed project: no class extends %s. Closed project: no subclass of %s overrides createComponentForm().',
					ClosedPlain::class,
					ClosedPlain::class,
				),
			],
		]);
	}

	private static function certain(string $class): string
	{
		return sprintf(
			'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
			$class,
			NotImplementedException::class,
		);
	}

	private static function possible(string $class): string
	{
		return sprintf(
			'Cloning %s may throw %s: nette/forms does not support cloning a form or container.',
			$class,
			NotImplementedException::class,
		);
	}

	private static function onlyFormsUnder(string ...$names): string
	{
		return sprintf(
			'A component-model container clones its attached children, and %s is attached to it here on every path: every component it may hold under %s is a form (what its factory creates and the analysed code adds there); assumes code outside the analysed files adds nothing there.',
			UiForm::class,
			implode(' and ', array_map(static fn (string $name): string => "'" . $name . "'", $names)),
		);
	}

	private static function mayHold(): string
	{
		return 'A component-model container clones its attached children, and a form may be one of them.';
	}

}
