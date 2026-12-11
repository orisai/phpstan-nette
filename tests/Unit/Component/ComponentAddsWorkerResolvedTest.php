<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Adds\TypedAddsCollector;
use OriPhpstan\Nette\Component\Adds\TypedAddsSiteCollector;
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
use function glob;

/**
 * @extends RuleTestCase<JudgedRule>
 */
// The facts whose workers cannot tell their value alone are judged at the end of the run without reflecting a class: a
// constructor's parameter by what the calls of the constructor pass, narrowed by their workers; a trait's `$this` by what
// each class using the trait makes of the fact; a value of a class unrelated to the container before a call whose
// parameters ClassProfiles cannot describe. Reflecting would record a dependency of the end-of-run rule on every class,
// which PHPStan evaluates on every run to decide whether to reuse its errors.
final class ComponentAddsWorkerResolvedTest extends RuleTestCase
{

	use VersionGroupGate;

	private const Fixtures = __DIR__ . '/../../Doubles/Component/WorkerResolved';

	private const NS = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\WorkerResolved\\';

	private const VENDOR = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\WorkerResolvedVendor\\';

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

	protected function getCollectors(): array
	{
		return [
			self::getContainer()->getByType(TypedAddsCollector::class),
			self::getContainer()->getByType(TypedAddsSiteCollector::class),
		];
	}

	public function testTheJudgementReflectsNothing(): void
	{
		$adds = self::getContainer()->getService('orisai.nette.component.adds');
		assert($adds instanceof ComponentAdds);
		$files = glob(self::Fixtures . '/*.php');
		self::assertNotFalse($files);
		$open = 'The container may hold children the analysis does not name: ';
		$before = clone $adds->statistics();
		$this->analyse($files, [
			[
				"Component 'located' does not exist on " . self::NS . 'LocatedPresenter.',
				10,
				'No path holds it here, and ' . self::NS . 'LocatedPresenter declares no createComponentLocated().',
			],
			[
				"Component 'called' may not exist on " . self::NS . 'CallingPresenter.',
				12,
				$open . self::NS . 'Calls::each() hands it to ' . self::VENDOR . 'EntityModel::each(), which the analysis '
					. "does not read. Check isset(\$container['called']) before reading it.",
			],
			[
				"Component 'conditioned' does not exist on " . self::NS . 'ConditionPresenter.',
				12,
				'No path holds it here, and ' . self::NS . 'ConditionPresenter declares no createComponentConditioned().',
			],
			[
				"Component 'handed' may not exist on " . self::NS . 'HandingPresenter.',
				12,
				$open . self::NS . 'ForwardingGrid::__construct() hands it to ' . self::VENDOR . 'ParentTakingGrid::__construct(), '
					. "which the analysis does not read. Check isset(\$container['handed']) before reading it.",
			],
			[
				"Component 'named' may not exist on " . self::NS . 'NamingControl.',
				12,
				$open . self::NS . 'AddsByName::addNamed() adds a child under a name that is not a literal. '
					. "Check isset(\$container['named']) before reading it.",
			],
			[
				"Component 'quiet' does not exist on " . self::NS . 'QuietPresenter.',
				12,
				'No path holds it here, and ' . self::NS . 'QuietPresenter declares no createComponentQuiet().',
			],
			[
				"Component 'refreshed' does not exist on " . self::NS . 'RefreshedPresenter.',
				12,
				'No path holds it here, and ' . self::NS . 'RefreshedPresenter declares no createComponentRefreshed().'
					. ' Closed project: no class extends ' . self::NS . 'RefreshedPresenter.',
			],
			[
				"Component 'selected' does not exist on " . self::NS . 'SelectingPresenter.',
				14,
				'No path holds it here, and ' . self::NS . 'SelectingPresenter declares no createComponentSelected().',
			],
			[
				"Component 'saved' does not exist on " . self::NS . 'SavingControl.',
				21,
				'No path holds it here, and ' . self::NS . 'SavingControl declares no createComponentSaved().',
			],
		]);
		$after = $adds->statistics();
		self::assertSame(
			['typed' => 0, 'reflected' => 0, 'fellBack' => 0],
			[
				'typed' => $after->typed - $before->typed,
				'reflected' => $after->reflected - $before->reflected,
				'fellBack' => $after->fellBack - $before->fellBack,
			],
		);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 2) . '/Fixtures/Component/phpstan-worker-resolved.neon'];
	}

}
