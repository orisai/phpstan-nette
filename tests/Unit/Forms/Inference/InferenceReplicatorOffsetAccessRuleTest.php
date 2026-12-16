<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use PHPStan\Rules\Arrays\NonexistentOffsetInArrayDimFetchRule;
use PHPStan\Rules\Rule;

/**
 * The core offsetAccess.notFound rule on replicator offsets, the error FormReplicatorType::hasOffsetValueType()
 * decides.
 *
 * @extends InferenceRuleTest<NonexistentOffsetInArrayDimFetchRule>
 */
final class InferenceReplicatorOffsetAccessRuleTest extends InferenceRuleTest
{

	/** @return NonexistentOffsetInArrayDimFetchRule */
	protected function getRule(): Rule
	{
		return self::getContainer()->getByType(NonexistentOffsetInArrayDimFetchRule::class);
	}

	public function testRuntimeIntOffsetOnReplicatorIsNotReported(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ReplicatorOffsetAccess.php'],
			[
				[
					'Offset 5 does not exist on array{1, 2, 3}.',
					45,
				],
				[
					'Offset 0 does not exist on Tests\\OriPhpstan\\Nette\\Doubles\\Forms\\Form\\AppForm.',
					73,
				],
				[
					'Offset 0 does not exist on Tests\\OriPhpstan\\Nette\\Doubles\\Forms\\Form\\FormContainer.',
					83,
				],
			],
		);
	}

}
