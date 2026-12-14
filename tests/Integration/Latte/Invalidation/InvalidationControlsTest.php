<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use OriPhpstan\Nette\Latte\Includes\TemplateTypeChecker;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * Matrix group D: the inverse controls, an edit re-analysing no more than it must, by the re-analysed count and set of
 * the first warm run.
 *
 * @group latte2
 */
final class InvalidationControlsTest extends LatteInvalidationMatrixCase
{

	/** Scenario 19: a comment-only edit re-analyses the edited file only, the floor of 1. */
	public function testCommentOnlyEditReanalysesNothingButTheEditedFile(): void
	{
		$this->assertScenario(
			'ctl-comment',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->commentedControlSource(),
					),
					'expect' => [],
					'maxReanalysed' => 1,
				],
			],
		);
	}

	/** Scenario 20: a whitespace-only edit. */
	public function testWhitespaceOnlyEditReanalysesNothingButTheEditedFile(): void
	{
		$this->assertScenario(
			'ctl-whitespace',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->controlSource(self::CONTROL, self::BASE_TEMPLATE) . "\n",
					),
					'expect' => [],
					'maxReanalysed' => 1,
				],
			],
		);
	}

	/**
	 * Scenario 21: an unrelated renderer's body edit reports a new finding on its own template and re-analyses only the
	 * renderer and that template.
	 */
	public function testUnrelatedRendererBodyEditReachesOnlyItsOwnTemplate(): void
	{
		$this->assertScenario(
			'ctl-unrelated',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchUnrelatedControl.php',
						$this->controlSource('ScratchUnrelatedControl', self::BASE_TEMPLATE, 'unrelated.latte'),
					),
					'expect' => [
						$this->mismatchError(
							self::BASE_TEMPLATE,
							'unrelated.latte',
							'ScratchUnrelatedControl',
							self::OTHER_TEMPLATE,
						),
					],
					'reanalysed' => ['ScratchUnrelatedControl.php', 'unrelated.latte'],
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write(
					'ScratchUnrelatedControl.php',
					$this->controlSource('ScratchUnrelatedControl', self::OTHER_TEMPLATE, 'unrelated.latte'),
				);
				$scenario->write('unrelated.latte', $this->templateFileSource(self::OTHER_TEMPLATE, "<p>u</p>\n"));
			},
		);
	}

	/** Scenario 24: a template's own body edit, its {templateType} and include sites untouched. */
	public function testTemplateBodyOnlyEditReanalysesNothingButTheTemplate(): void
	{
		$this->assertScenario(
			'ctl-template-body',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'shared.latte',
						$this->templateFileSource(self::BASE_TEMPLATE, "<p>shared</p>\n<p>and more</p>\n"),
					),
					'expect' => [],
					'maxReanalysed' => 1,
				],
			],
		);
	}

	/**
	 * Scenario 22: a Latte parameter change discards the whole cache and the new templateTypeRequired value reaches the
	 * consumer.
	 */
	public function testLatteParameterChangeReachesTheConsumer(): void
	{
		$this->assertScenario(
			'ctl-parameter',
			[
				[
					'mutate' => function (): void {
						$this->setParameter('orisai.nette.latte.templateTypeRequired', true);
					},
					'expect' => [
						'floor.latte:1 :: ' . TemplateTypeChecker::REQUIRED_IDENTIFIER
						. ' :: Template has no {templateType} and renderer ScratchFloorControl pairs the default '
						. 'template class.',
					],
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write(
					'ScratchFloorControl.php',
					$this->controlSource('ScratchFloorControl', null, 'floor.latte'),
				);
				$scenario->write('floor.latte', $this->templateFileSource(null, "<p>floor</p>\n"));
			},
		);
	}

	private function commentedControlSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

// A comment carrying no semantic content whatsoever.
class ScratchControl extends \Nette\Application\UI\Control
{

	public function formatTemplateClass(): ?string
	{
		return ScratchBaseTemplate::class;
	}

	public function render(): void
	{
		$this->getTemplate()->setFile(__DIR__ . '/shared.latte');
	}

}

PHP;
	}

}
