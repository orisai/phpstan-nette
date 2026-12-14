<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use OriPhpstan\Nette\Latte\Includes\TemplateTypeChecker;
use OriPhpstan\Nette\Latte\Rule\LatteDiscoveryRule;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * Matrix group C: body-only edits, every signature unchanged, reach the linked template.
 *
 * @group latte2
 */
final class BodyLevelInvalidationTest extends LatteInvalidationMatrixCase
{

	/**
	 * Scenario 12: an added setFile links a clean template to a second renderer whose verdict disagrees, and the
	 * finding appears.
	 */
	public function testStatementAddedInsideAMethodBody(): void
	{
		$this->assertScenario(
			'body-add',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->twoTemplateControlSource(self::BASE_TEMPLATE),
					),
					'expect' => [
						$this->mismatchError(
							self::BASE_TEMPLATE,
							'second.latte',
							self::CONTROL,
							self::OTHER_TEMPLATE,
						),
					],
				],
			],
			fn (InvalidationScenario $scenario) => $this->seedSecondTemplate($scenario),
		);
	}

	/** Scenario 13: a removed statement makes the finding disappear from a template whose bytes did not change. */
	public function testStatementRemovedFromAMethodBody(): void
	{
		$this->assertScenario(
			'body-remove',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->controlSource(self::CONTROL, self::BASE_TEMPLATE),
					),
					'expect' => [],
				],
			],
			function (InvalidationScenario $scenario): void {
				$this->seedSecondTemplate($scenario);
				$scenario->write(self::CONTROL . '.php', $this->twoTemplateControlSource(self::BASE_TEMPLATE));
			},
			[$this->mismatchError(self::BASE_TEMPLATE, 'second.latte', self::CONTROL, self::OTHER_TEMPLATE)],
		);
	}

	/** Scenario 14: one statement edited inside the convention hook, signature and docblocks unchanged. */
	public function testStatementEditedInsideAMethodBody(): void
	{
		$this->assertScenario(
			'body-edit',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->controlSource(self::CONTROL, self::OTHER_TEMPLATE),
					),
					'expect' => [$this->mismatchError(self::OTHER_TEMPLATE)],
				],
				// And back again: the warm run must stop reporting a mismatch against a class the renderer does not pair any more,
				// not keep it at "0 files will be reanalysed".
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->controlSource(self::CONTROL, self::BASE_TEMPLATE),
					),
					'expect' => [],
				],
			],
		);
	}

	/** Scenario 15: a conditional wrapped around an existing statement, no signature byte changed. */
	public function testConditionalWrappedAroundAnExistingStatement(): void
	{
		$this->assertScenario(
			'body-conditional',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->conditionalControlSource(self::OTHER_TEMPLATE),
					),
					'expect' => [$this->mismatchError(self::OTHER_TEMPLATE)],
				],
			],
		);
	}

	/** Scenario 16: a body edit in a parent class in another file, the renderer's own file unchanged. */
	public function testBodyEditInAParentClass(): void
	{
		$this->assertScenario(
			'body-parent',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchBaseControl.php',
						$this->hookOnlyClassSource('ScratchBaseControl', self::OTHER_TEMPLATE),
					),
					'expect' => [$this->mismatchError(self::OTHER_TEMPLATE)],
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write(
					'ScratchBaseControl.php',
					$this->hookOnlyClassSource('ScratchBaseControl', self::BASE_TEMPLATE),
				);
				$scenario->write(
					self::CONTROL . '.php',
					$this->controlSource(self::CONTROL, null, 'shared.latte', 'ScratchBaseControl'),
				);
			},
		);
	}

	/**
	 * Scenario 17: a body edit in a trait the renderer uses reaches the template through the renderer's render facts.
	 */
	public function testBodyEditInATraitTheRendererUsesReachesTheTemplate(): void
	{
		$this->assertScenario(
			'body-trait',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchTemplateClassTrait.php',
						$this->traitSource(self::OTHER_TEMPLATE),
					),
					'expect' => [$this->mismatchError(self::OTHER_TEMPLATE)],
					'reanalysed' => [self::CONTROL . '.php', 'ScratchTemplateClassTrait.php', 'shared.latte'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchTemplateClassTrait.php',
						$this->traitSource(self::BASE_TEMPLATE),
					),
					'expect' => [],
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchTemplateClassTrait.php', $this->traitSource(self::BASE_TEMPLATE));
				$scenario->write(self::CONTROL . '.php', $this->traitUsingControlSource());
			},
		);
	}

	/** Scenario 18: the hook two classes up the hierarchy, through an untouched intermediate class. */
	public function testBodyEditTwoClassesUpTheHierarchy(): void
	{
		$this->assertScenario(
			'body-multihop',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchBaseControl.php',
						$this->hookOnlyClassSource('ScratchBaseControl', self::OTHER_TEMPLATE),
					),
					'expect' => [$this->mismatchError(self::OTHER_TEMPLATE)],
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write(
					'ScratchBaseControl.php',
					$this->hookOnlyClassSource('ScratchBaseControl', self::BASE_TEMPLATE),
				);
				$scenario->write(
					'ScratchMiddleControl.php',
					"<?php declare(strict_types = 1);\n\nclass ScratchMiddleControl extends ScratchBaseControl\n{\n\n}\n",
				);
				$scenario->write(
					self::CONTROL . '.php',
					$this->controlSource(self::CONTROL, null, 'shared.latte', 'ScratchMiddleControl'),
				);
			},
		);
	}

	/** Scenario 19: a static convention return in a trait retargeted, reverted and made dynamic. */
	public function testStaticConventionReturnEditedInATrait(): void
	{
		$secondMismatch = $this->mismatchError(
			self::BASE_TEMPLATE,
			'second.latte',
			self::CONTROL,
			self::OTHER_TEMPLATE,
		);
		$sharedOrphan = 'shared.latte:1 :: ' . TemplateTypeChecker::ORPHAN_IDENTIFIER
			. ' :: No analysable render, include or layout path reaches this template file.';

		$this->assertScenario(
			'body-convention-return',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchTemplateFileTrait.php',
						$this->templateFileTraitSource('second.latte'),
					),
					'expect' => [$secondMismatch, $sharedOrphan],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchTemplateFileTrait.php',
						$this->templateFileTraitSource('shared.latte'),
					),
					'expect' => [],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchTemplateFileTrait.php',
						$this->templateFileTraitSource("' . \$this->getName() . '.latte"),
					),
					'expect' => [
						'ScratchControl.php:15 :: ' . LatteDiscoveryRule::OPAQUE_IDENTIFIER
						. ' :: Template file discovery is opaque. | convention method templateFile declared by ScratchTemplateFileTrait has no assigned discovery formula.',
						$sharedOrphan,
					],
				],
			],
			function (InvalidationScenario $scenario): void {
				$this->seedSecondTemplate($scenario);
				$scenario->write('ScratchTemplateFileTrait.php', $this->templateFileTraitSource('shared.latte'));
				$scenario->write(self::CONTROL . '.php', <<<'PHP'
<?php declare(strict_types = 1);

class ScratchControl extends \Nette\Application\UI\Control
{

	use ScratchTemplateFileTrait;

	public function formatTemplateClass(): ?string
	{
		return ScratchBaseTemplate::class;
	}

	public function render(): void
	{
		$this->getTemplate()->setFile($this->templateFile());
	}

}

PHP);
			},
		);
	}

	private function seedSecondTemplate(InvalidationScenario $scenario): void
	{
		$scenario->write('second.latte', $this->templateFileSource(self::OTHER_TEMPLATE, "<p>second</p>\n"));
		$scenario->write(
			self::SECOND_CONTROL . '.php',
			$this->controlSource(self::SECOND_CONTROL, self::OTHER_TEMPLATE, 'second.latte'),
		);
	}

	private function templateFileTraitSource(string $templateRelPath): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

trait ScratchTemplateFileTrait
{

	protected function templateFile(): string
	{
		return __DIR__ . '/$templateRelPath';
	}

}

PHP;
	}

	private function twoTemplateControlSource(string $pairedTemplate): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

class ScratchControl extends \Nette\Application\UI\Control
{

	public function formatTemplateClass(): ?string
	{
		return $pairedTemplate::class;
	}

	public function render(): void
	{
		\$this->getTemplate()->setFile(__DIR__ . '/shared.latte');
	}

	public function renderSecond(): void
	{
		\$this->getTemplate()->setFile(__DIR__ . '/second.latte');
	}

}

PHP;
	}

	private function conditionalControlSource(string $pairedTemplate): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

class ScratchControl extends \Nette\Application\UI\Control
{

	public function formatTemplateClass(): ?string
	{
		if (\$this->getName() !== null) {
			return $pairedTemplate::class;
		}

		return $pairedTemplate::class;
	}

	public function render(): void
	{
		\$this->getTemplate()->setFile(__DIR__ . '/shared.latte');
	}

}

PHP;
	}

	private function traitSource(string $pairedTemplate): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

trait ScratchTemplateClassTrait
{

	public function formatTemplateClass(): ?string
	{
		return $pairedTemplate::class;
	}

}

PHP;
	}

	private function traitUsingControlSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

class ScratchControl extends \Nette\Application\UI\Control
{

	use ScratchTemplateClassTrait;

	public function render(): void
	{
		$this->getTemplate()->setFile(__DIR__ . '/shared.latte');
	}

}

PHP;
	}

	private function hookOnlyClassSource(string $className, string $pairedTemplate): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

abstract class $className extends \Nette\Application\UI\Control
{

	public function formatTemplateClass(): ?string
	{
		return $pairedTemplate::class;
	}

}

PHP;
	}

}
