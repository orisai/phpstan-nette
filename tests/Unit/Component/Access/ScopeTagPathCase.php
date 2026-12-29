<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Access;

use OriPhpstan\Nette\Component\Access\ScopeTagPathRule;
use OriPhpstan\Nette\Component\ComponentAddsJudgementRule;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\JudgedRule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function dirname;

/**
 * @extends RuleTestCase<JudgedRule>
 */
abstract class ScopeTagPathCase extends RuleTestCase
{

	use VersionGroupGate;

	protected function getRule(): Rule
	{
		$existence = self::getContainer()->getService('orisai.nette.component.childExistence');
		assert($existence instanceof ChildExistence);

		return new JudgedRule(
			new ScopeTagPathRule(TestGuard::of(self::getContainer()), $existence, true),
			self::getContainer()->getByType(ComponentAddsJudgementRule::class),
		);
	}

	public function testAPathTheClassHoldsNoComponentAt(): void
	{
		$class = 'Tests\OriPhpstan\Nette\Doubles\Component\Access\Tags\PathControl';
		$scope = '@orisai-nette-component-scope parent write ';
		$this->analyse([dirname(__DIR__, 3) . '/Doubles/Component/Access/Tags/PathControl.php'], [
			[$scope . "from has no effect, $class has no component 'from'.", 17],
			[$scope . "form-emial has no effect, $class has no component 'form-emial'.", 17],
		]);
	}

}
