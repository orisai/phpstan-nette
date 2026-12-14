<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use const PHP_VERSION_ID;

/**
 * Matrix group B: in-file signature-changing edits PHPStan's result cache propagates itself, plus the line attribution
 * of the findings.
 *
 * @group latte2
 */
final class SignatureLevelInvalidationTest extends LatteInvalidationMatrixCase
{

	private const FLOOR_TEMPLATE = 'Nette\Application\UI\Template';

	/** Read only from the template's synthesized locals, which shipmonk's dead-property rule cannot see. */
	private const DEAD_PROPERTY_IGNORE = ' // @phpstan-ignore shipmonk.deadProperty.neverRead';

	private const NATIVE_INT_PROPERTY = "\tpublic int \$count = 0;" . self::DEAD_PROPERTY_IGNORE . "\n";

	private const DOCBLOCK_INT_PROPERTY = "\t/** @var int */\n\tpublic \$count = 0;"
		. self::DEAD_PROPERTY_IGNORE . "\n";

	private const DOCBLOCK_STRING_PROPERTY = "\t/** @var string */\n\tpublic \$count = '';"
		. self::DEAD_PROPERTY_IGNORE . "\n";

	/** Scenario 7: a convention hook method added reaches the template and silences the finding. */
	public function testMethodAdded(): void
	{
		$this->assertScenario(
			'sig-method-added',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->controlSource(self::CONTROL, self::BASE_TEMPLATE),
					),
					'expect' => [],
				],
			],
			fn (InvalidationScenario $scenario) => $scenario->write(
				self::CONTROL . '.php',
				$this->controlSource(self::CONTROL, null),
			),
			[$this->mismatchError(self::FLOOR_TEMPLATE)],
		);
	}

	/** Scenario 8: a method removed. */
	public function testMethodRemoved(): void
	{
		$this->assertScenario(
			'sig-method-removed',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->controlSource(self::CONTROL, null),
					),
					'expect' => [$this->mismatchError(self::FLOOR_TEMPLATE)],
				],
			],
		);
	}

	/** Scenario 9: the paired class gains the declared class as a parent in a third file, and the finding clears. */
	public function testClassSignatureChanged(): void
	{
		$this->assertScenario(
			'sig-extends-changed',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::OTHER_TEMPLATE . '.php',
						$this->templateSource(self::OTHER_TEMPLATE, self::BASE_TEMPLATE),
					),
					'expect' => [],
				],
			],
			fn (InvalidationScenario $scenario) => $scenario->write(
				self::CONTROL . '.php',
				$this->controlSource(self::CONTROL, self::OTHER_TEMPLATE),
			),
			[$this->mismatchError(self::OTHER_TEMPLATE)],
		);
	}

	/** Scenario 10: a property of the declared template class removed and added back, the template file untouched. */
	public function testPropertyRemovedAndAddedBack(): void
	{
		$this->assertScenario(
			'sig-property',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::BASE_TEMPLATE . '.php',
						$this->templateSource(self::BASE_TEMPLATE),
					),
					'expect' => [$this->undefinedCountError()],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::BASE_TEMPLATE . '.php',
						$this->countingTemplateSource(self::NATIVE_INT_PROPERTY),
					),
					'expect' => [],
				],
			],
			fn (InvalidationScenario $scenario) => $this->seedCountingCorpus($scenario, self::NATIVE_INT_PROPERTY),
		);
	}

	/** Scenario 11: only the docblock type annotation changed. */
	public function testDocblockTypeAnnotationChanged(): void
	{
		$this->assertScenario(
			'sig-docblock',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::BASE_TEMPLATE . '.php',
						$this->countingTemplateSource(self::DOCBLOCK_STRING_PROPERTY),
					),
					'expect' => [$this->strRepeatError()],
				],
			],
			fn (InvalidationScenario $scenario) => $this->seedCountingCorpus($scenario, self::DOCBLOCK_INT_PROPERTY),
		);
	}

	/** Scenario 23: the {templateType} declaration moves to another line, and the finding follows it. */
	public function testTemplateTypeDeclarationMovedToAnotherLine(): void
	{
		$this->assertScenario(
			'sig-templatetype-line',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'shared.latte',
						"{* leading comment *}\n" . $this->templateFileSource(self::BASE_TEMPLATE),
					),
					'expect' => [
						$this->mismatchError(
							self::OTHER_TEMPLATE,
							'shared.latte',
							self::CONTROL,
							self::BASE_TEMPLATE,
							2,
						),
					],
				],
			],
			fn (InvalidationScenario $scenario) => $scenario->write(
				self::CONTROL . '.php',
				$this->controlSource(self::CONTROL, self::OTHER_TEMPLATE),
			),
			[$this->mismatchError(self::OTHER_TEMPLATE)],
		);
	}

	private function seedCountingCorpus(InvalidationScenario $scenario, string $property): void
	{
		$scenario->write(self::BASE_TEMPLATE . '.php', $this->countingTemplateSource($property));
		$scenario->write(
			'shared.latte',
			$this->templateFileSource(self::BASE_TEMPLATE, "{=str_repeat('x', \$count)}\n"),
		);
	}

	private function countingTemplateSource(string $property): string
	{
		return $this->templateSource(self::BASE_TEMPLATE, '\Nette\Bridges\ApplicationLatte\Template', $property);
	}

	private function undefinedCountError(): string
	{
		return 'shared.latte:2 :: variable.undefined :: Undefined variable: $count';
	}

	private function strRepeatError(): string
	{
		return 'shared.latte:2 :: argument.type :: Parameter #2 $' . self::strRepeatCountParameter()
			. ' of function str_repeat expects int, string given.';
	}

	/** PHPStan's function map names it, not the runtime's reflection (7.4 reflects `$mult`). */
	private static function strRepeatCountParameter(): string
	{
		return PHP_VERSION_ID >= 80000 ? 'times' : 'multiplier';
	}

}
