<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\ComponentShapeAssertRule;
use OriPhpstan\Nette\Forms\Rule\ComponentShapeDescriber;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\ChoiceAcceptedSet;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;

/**
 * @extends InferenceRuleTest<ComponentShapeAssertRule>
 */
final class InferenceFormAddsShapeTest extends InferenceRuleTest
{

	/** @return ComponentShapeAssertRule */
	protected function getRule(): Rule
	{
		return new ComponentShapeAssertRule(
			TestGuard::of(self::getContainer()),
			true,
			new ComponentShapeDescriber(
				self::getContainer()->getByType(ContainerModel::class),
				self::getContainer()->getByType(TypeStringResolver::class),
				self::createReflectionProvider(),
			),
		);
	}

	public function testAnnotatedAddersResolve(): void
	{
		$this->assertShapesMatch([__DIR__ . '/Fixtures/Rule/FormAdds.php'], 1);
	}

	/**
	 * A form subclass building one specific form keeps the controls the vendor add calls inside its build method
	 * register.
	 */
	public function testSpecificFormSubclassesKeepTheirControls(): void
	{
		$this->assertShapesMatch([
			__DIR__ . '/Fixtures/Rule/SpecificFormSubclass.php',
			__DIR__ . '/Fixtures/Rule/SpecificProjectBaseForm.php',
			__DIR__ . '/Fixtures/Rule/SpecificPrivateBuildForm.php',
			__DIR__ . '/Fixtures/Rule/SpecificProtectedBuildForm.php',
			__DIR__ . '/Fixtures/Rule/SpecificVendorParentForm.php',
			__DIR__ . '/Fixtures/Rule/SpecificNestedBuildForm.php',
			__DIR__ . '/Fixtures/Rule/SpecificFactoryBuiltForm.php',
		], 1);
	}

	/**
	 * @param list<string> $files
	 */
	private function assertShapesMatch(array $files, int $widenedFrom332): void
	{
		$mismatches = [];
		$widened = 0;
		foreach ($this->gatherAnalyserErrors($files) as $error) {
			if (ChoiceAcceptedSet::isWidenedOnly($error->getMessage())) {
				$widened++;
			} else {
				$mismatches[] = $error->getLine() . ': ' . $error->getMessage();
			}
		}

		self::assertSame([], $mismatches);
		self::assertSame(InstalledVersionsGuard::satisfies('nette/forms', '>=3.3.2') ? $widenedFrom332 : 0, $widened);
	}

}
