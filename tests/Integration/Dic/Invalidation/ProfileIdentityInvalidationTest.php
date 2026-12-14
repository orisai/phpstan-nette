<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * A profile renamed, added or reordered without any container file changing reaches the result cache salt; not bounded
 * by maxReanalysed, as it moves every consumer's answer.
 */
final class ProfileIdentityInvalidationTest extends DicInvalidationMatrixCase
{

	public function testProfileRenamedWithoutAnyContainerFileChanging(): void
	{
		$this->assertScenario('profile-renamed', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $this->writeLoader(
					$scenario,
					"\t'alpha' => 'alpha',\n\t'delta' => 'beta',",
				),
				'expect' => $this->seedErrors('alpha, delta'),
			],
		]);
	}

	public function testProfileAddedOntoAnAlreadyHashedContainerFile(): void
	{
		$this->assertScenario('profile-duplicated', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $this->writeLoader(
					$scenario,
					"\t'alpha' => 'alpha',\n\t'beta' => 'beta',\n\t'epsilon' => 'beta',",
				),
				'expect' => $this->seedErrors('alpha, beta, epsilon'),
			],
		]);
	}

	public function testProfileRemoved(): void
	{
		$this->assertScenario('profile-removed', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $this->writeLoader(
					$scenario,
					"\t'alpha' => 'alpha',",
				),
				'expect' => $this->seedErrors('alpha'),
			],
		]);
	}

}
