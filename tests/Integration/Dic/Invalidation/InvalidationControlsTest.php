<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * Every row asserts the result cache was restored and the edit stayed granular, before comparing errors; a neon-comment
 * edit rebuilds the container and moves no answer.
 */
final class InvalidationControlsTest extends DicInvalidationMatrixCase
{

	public function testServiceClassBodyEdit(): void
	{
		$this->assertScenario('control-body', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'FooService.php',
					$this->fooService("\t\treturn 42;"),
				),
				'expect' => $this->seedErrors(),
				'maxReanalysed' => 1,
			],
		]);
	}

	public function testCommentOnlyEditInAServiceClass(): void
	{
		$this->assertScenario('control-comment', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'FooService.php',
					$this->fooService("\t\t// the value nothing in this corpus reads\n\t\treturn 1;"),
				),
				'expect' => $this->seedErrors(),
				'maxReanalysed' => 1,
			],
		]);
	}

	public function testUnrelatedFileBodyEdit(): void
	{
		$this->assertScenario('control-unrelated', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'Unrelated.php',
					$this->unrelated('7'),
				),
				'expect' => $this->seedErrors(),
				'maxReanalysed' => 1,
			],
		]);
	}

	/**
	 * nette/di 3.2 suffixes a rebuilt container class with random bytes, so the comment changes the container file
	 * there, and still no answer moves.
	 */
	public function testCommentOnlyEditInANeonConfig(): void
	{
		$this->assertScenario('control-neon-comment', [
			[
				'mutate' => function (InvalidationScenario $scenario): void {
					$this->writeConfig(
						$scenario,
						'alpha',
						"# a comment the compiled container cannot carry\n" . $this->readConfig($scenario, 'alpha'),
					);
				},
				'expect' => $this->seedErrors(),
				'reanalysed' => [],
			],
		]);
	}

}
