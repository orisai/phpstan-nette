<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * Matrix group A: a class or template file appears, disappears, or the class-to-file mapping is rearranged.
 *
 * @group latte2
 */
final class FileLevelInvalidationTest extends LatteInvalidationMatrixCase
{

	/** Scenario 1: a class file added; shared.latte and its dependencies unchanged. */
	public function testClassFileAdded(): void
	{
		$this->assertScenario(
			'file-class-added',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::SECOND_CONTROL . '.php',
						$this->controlSource(self::SECOND_CONTROL, self::OTHER_TEMPLATE),
					),
					'expect' => [$this->secondControlMismatch()],
				],
			],
		);
	}

	/** Scenario 2: a class file removed; the finding disappears from an unchanged template. */
	public function testClassFileRemoved(): void
	{
		$this->assertScenario(
			'file-class-removed',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete(
						self::SECOND_CONTROL . '.php',
					),
					'expect' => [],
				],
			],
			fn (InvalidationScenario $scenario) => $this->seedSecondControl($scenario),
			[$this->secondControlMismatch()],
		);
	}

	/** Scenario 3: a file renamed, its class untouched; the finding stays. */
	public function testClassFileRenamed(): void
	{
		$this->assertScenario(
			'file-renamed',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->rename(
						self::SECOND_CONTROL . '.php',
						'RenamedSecondControl.php',
					),
					'expect' => [$this->secondControlMismatch()],
				],
			],
			fn (InvalidationScenario $scenario) => $this->seedSecondControl($scenario),
			[$this->secondControlMismatch()],
		);
	}

	/** Scenario 4: a class moved between two existing files, only the class-to-file mapping changing. */
	public function testClassMovedBetweenExistingFiles(): void
	{
		$this->assertScenario(
			'file-class-moved',
			[
				[
					'mutate' => function (InvalidationScenario $scenario): void {
						$scenario->delete(self::SECOND_CONTROL . '.php');
						$scenario->write(
							self::OTHER_TEMPLATE . '.php',
							$this->templateSource(self::OTHER_TEMPLATE)
							. $this->movedControlSource(self::OTHER_TEMPLATE),
						);
					},
					'expect' => [$this->secondControlMismatch()],
				],
			],
			fn (InvalidationScenario $scenario) => $this->seedSecondControl($scenario),
			[$this->secondControlMismatch()],
		);
	}

	/** Scenario 5: a template file added as the setFile target of an untouched renderer. */
	public function testTemplateFileAdded(): void
	{
		$this->assertScenario(
			'file-template-added',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'second.latte',
						$this->templateFileSource(self::OTHER_TEMPLATE, "<p>second</p>\n"),
					),
					'expect' => [$this->secondTemplateMismatch()],
				],
			],
			fn (InvalidationScenario $scenario) => $this->seedSecondTemplateRenderer($scenario),
		);
	}

	/** Scenario 6: a template file removed. */
	public function testTemplateFileRemoved(): void
	{
		$this->assertScenario(
			'file-template-removed',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete('second.latte'),
					'expect' => [],
				],
			],
			function (InvalidationScenario $scenario): void {
				$this->seedSecondTemplateRenderer($scenario);
				$scenario->write('second.latte', $this->templateFileSource(self::OTHER_TEMPLATE, "<p>second</p>\n"));
			},
			[$this->secondTemplateMismatch()],
		);
	}

	private function seedSecondControl(InvalidationScenario $scenario): void
	{
		$scenario->write(
			self::SECOND_CONTROL . '.php',
			$this->controlSource(self::SECOND_CONTROL, self::OTHER_TEMPLATE),
		);
	}

	private function seedSecondTemplateRenderer(InvalidationScenario $scenario): void
	{
		$scenario->write(
			self::SECOND_CONTROL . '.php',
			$this->controlSource(self::SECOND_CONTROL, self::BASE_TEMPLATE, 'second.latte'),
		);
	}

	private function secondControlMismatch(): string
	{
		return $this->mismatchError(self::OTHER_TEMPLATE, 'shared.latte', self::SECOND_CONTROL);
	}

	private function secondTemplateMismatch(): string
	{
		return $this->mismatchError(
			self::BASE_TEMPLATE,
			'second.latte',
			self::SECOND_CONTROL,
			self::OTHER_TEMPLATE,
		);
	}

	private function movedControlSource(string $pairedTemplate): string
	{
		return <<<PHP

class ScratchSecondControl extends \Nette\Application\UI\Control
{

	public function formatTemplateClass(): ?string
	{
		return $pairedTemplate::class;
	}

	public function render(): void
	{
		\$this->getTemplate()->setFile(__DIR__ . '/shared.latte');
	}

}

PHP;
	}

}
