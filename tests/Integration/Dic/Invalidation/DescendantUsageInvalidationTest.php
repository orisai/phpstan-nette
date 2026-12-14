<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function array_merge;

/**
 * A hierarchy edit of a class the container constructs without it being a service, against a byte-identical container:
 * DicUsageProvider's answer follows, the same in the main process and a worker.
 */
final class DescendantUsageInvalidationTest extends DicInvalidationMatrixCase
{

	private const AncestorConstructorDead = 'HelperBase.php:6 :: shipmonk.deadMethod :: Unused HelperBase::__construct';

	/**
	 * Only Helper.php is re-analysed (maxReanalysed 1) while the verdict follows: a fix discarding the cache or salting
	 * the hierarchy fails here.
	 */
	public function testDescendantHierarchyEditWithoutAnyContainerFileChanging(): void
	{
		$this->assertScenario('descendant-hierarchy', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'Helper.php',
					$this->detachedHelper(),
				),
				'expect' => array_merge($this->seedErrors(), [self::AncestorConstructorDead]),
				'maxReanalysed' => 1,
			],
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'Helper.php',
					$this->helper(),
				),
				'expect' => $this->seedErrors(),
				'maxReanalysed' => 1,
			],
		]);
	}

	/**
	 * The answer is the same with and without the corpus autoloader registered, as in the main process and a worker on
	 * one tree.
	 */
	public function testDescendantVerdictDoesNotDependOnAutoloadState(): void
	{
		$stated = self::errorText($this->seedErrors());

		self::assertSame($stated, $this->settledErrorText('descendant-autoloaded', true));
		self::assertSame($stated, $this->settledErrorText('descendant-not-autoloaded', false));
	}

}
