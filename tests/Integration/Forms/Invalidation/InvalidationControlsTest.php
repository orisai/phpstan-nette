<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function array_merge;

/**
 * Groups D and E: every row asserts the result cache was restored and the edit stayed granular before comparing errors;
 * the config row is unbounded, a parameter change discards the cache.
 */
final class InvalidationControlsTest extends FormsInvalidationMatrixCase
{

	private const FACTORY_DOCBLOCK = "\n\t/**\n\t * Builds the form this control's factory forwards to.\n\t */";

	private const FACTORY_DOCBLOCK_REINDENTED
		= "\n\t/**\n\t *    Builds the form this control's factory     forwards to.\n\t */";

	public function testCommentOnlyEditInAFormBearingFile(): void
	{
		$this->assertScenario('e1-comment-only', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchForm.php',
					$this->formSource(
						"\t\t// the field every consumer in this corpus reads\n"
						. "\t\t\$this->addText('ctorField');\n",
					),
				),
				'expect' => $this->seedErrors(),
				'maxReanalysed' => 1,
			],
		]);
	}

	public function testWhitespaceOnlyEditInAFormBearingFile(): void
	{
		$this->assertScenario('e2-whitespace-only', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchForm.php',
					$this->formSource("\n\t\t\$this->addText('ctorField');\n\n"),
				),
				'expect' => $this->seedErrors(),
				'maxReanalysed' => 1,
			],
		]);
	}

	/**
	 * Doc comments are IN a shape source's digest - `@orisai-nette-form-*` annotations and PHPDoc types are shape
	 * inputs - with their whitespace collapsed; the bound is 2, as a changed PHPDoc moves an exported node.
	 */
	public function testDocCommentReindentInAFormBearingFile(): void
	{
		$this->assertScenario(
			'e3-doccomment-reindent',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchFormFactory.php',
						$this->formFactorySource(
							"\t\t\$form->addText('factoryField');\n",
							self::FACTORY_DOCBLOCK_REINDENTED,
						),
					),
					'expect' => $this->seedErrors(),
					'maxReanalysed' => 2,
				],
			],
			fn (InvalidationScenario $scenario) => $scenario->write(
				'ScratchFormFactory.php',
				$this->formFactorySource("\t\t\$form->addText('factoryField');\n", self::FACTORY_DOCBLOCK),
			),
		);
	}

	/** Step 1 demands a new finding in the edited file in the same run that re-analyses at most one file. */
	public function testUnrelatedFileBodyEditStaysGranular(): void
	{
		$this->assertScenario('e4-unrelated-body', [
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchUnrelated.php',
					$this->unrelatedSource('2'),
				),
				'expect' => $this->seedErrors(),
				'maxReanalysed' => 1,
			],
			[
				'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'ScratchUnrelated.php',
					$this->unrelatedSource("'not an int'"),
				),
				'expect' => array_merge($this->seedErrors(), [
					'ScratchUnrelated.php:8 :: return.type :: '
					. 'Method ScratchUnrelated::value() should return int but returns string.',
				]),
				'maxReanalysed' => 1,
			],
		]);
	}

	/**
	 * Switching the extension off takes the five dumps away; the setRequired() consumer keeps the class the component
	 * tree gives it.
	 */
	public function testFormsParameterChangeReachesTheConsumers(): void
	{
		$this->assertScenario('d1-parameter', [
			[
				'mutate' => function (): void {
					$this->setParameter('orisai.nette.forms.enabled', false);
				},
				'expect' => [],
			],
			[
				'mutate' => function (): void {
					$this->setParameter('orisai.nette.forms.enabled', true);
				},
				'expect' => $this->seedErrors(),
			],
		]);
	}

}
