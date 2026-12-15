<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Rule\LatteVarTypeExpressionRule;
use OriPhpstan\Nette\Latte\Rule\VarTypeExpressionChecker;
use PHPStan\Analyser\Error;
use PHPStan\PhpDoc\TypeNodeResolver;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPStan\Type\FileTypeMapper;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_map;
use function sprintf;

/**
 * Collected through gatherAnalyserErrors(): the generated template class is not reflectable in a RuleTestCase
 * container, so the fixtures type through template-local assignments only.
 *
 * @extends RuleTestCase<LatteVarTypeExpressionRule>
 *
 * @group latte2
 */
final class LatteVarTypeExpressionRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const NarrowingFixtureFile = __DIR__ . '/../Fixtures/Rule/vartype-expression-narrowing.latte';

	private const WideningFixtureFile = __DIR__ . '/../Fixtures/Rule/vartype-expression-widening.latte';

	private const NativeTypeFixtureFile = __DIR__ . '/../Fixtures/Rule/vartype-expression-native-type.latte';

	private const PhpDocTypeFixtureFile = __DIR__ . '/../Fixtures/Rule/vartype-expression-phpdoc-type.latte';

	private const ForeachFixtureFile = __DIR__ . '/../Fixtures/Rule/vartype-expression-foreach.latte';

	private const SameLineFixtureFile = __DIR__ . '/../Fixtures/Rule/vartype-expression-same-line.latte';

	private const SameLineOrderFixtureFile = __DIR__ . '/../Fixtures/Rule/vartype-expression-same-line-order.latte';

	private const LiteralFixtureFile = __DIR__ . '/../Fixtures/Rule/vartype-expression-literal.latte';

	private const CheckerFixtureFile = __DIR__ . '/../Fixtures/Rule/vartype-expression-checker.latte';

	private const BlockBoundaryFixtureFile = __DIR__ . '/../Fixtures/Rule/vartype-expression-block-boundary.latte';

	private bool $reportWrongPhpDocType = true;

	private bool $reportAnyTypeWidening = true;

	protected function getRule(): Rule
	{
		return new LatteVarTypeExpressionRule(
			TestGuard::latte(),
			new TemplateEdgeIndex(new LatteUniverse([], ''), TestAdapter::accessor()),
			self::getContainer()->getByType(TypeStringResolver::class),
			new VarTypeExpressionChecker(
				self::getContainer()->getByType(TypeNodeResolver::class),
				self::getContainer()->getByType(FileTypeMapper::class),
				$this->reportWrongPhpDocType,
				$this->reportAnyTypeWidening,
			),
		);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-test-vartype-expression.neon'];
	}

	public function testNarrowingIsSilentUnderBothOptions(): void
	{
		self::assertSame([], $this->reported(self::NarrowingFixtureFile));
	}

	public function testNarrowingIsSilentWhenBothOptionsAreOff(): void
	{
		$this->reportWrongPhpDocType = false;
		$this->reportAnyTypeWidening = false;

		self::assertSame([], $this->reported(self::NarrowingFixtureFile));
	}

	public function testIncompatibleNativeTypeIsReportedWithBothOptionsOff(): void
	{
		$this->reportWrongPhpDocType = false;
		$this->reportAnyTypeWidening = false;

		self::assertSame(
			['02 orisai.nette.latte.varTypeNativeType {varType} for $wrong with type string is not subtype of native type 1.'],
			$this->reported(self::NativeTypeFixtureFile),
		);
	}

	public function testIncompatibleNativeTypeIsAlsoReportedUnderTheStrictDefaults(): void
	{
		self::assertSame(
			['02 orisai.nette.latte.varTypeNativeType {varType} for $wrong with type string is not subtype of native type 1.'],
			$this->reported(self::NativeTypeFixtureFile),
		);
	}

	/** A literal right-hand side keeps core's leniency: widening it stays silent with both options on. */
	public function testALiteralRightHandSideKeepsCoreLeniencyUnderBothOptions(): void
	{
		self::assertSame([], $this->reported(self::LiteralFixtureFile));
	}

	// === reportAnyTypeWideningInVarType, both states ===

	public function testWideningIsSilentWhenTheWideningOptionIsOff(): void
	{
		$this->reportAnyTypeWidening = false;

		self::assertSame([], $this->reported(self::WideningFixtureFile));
	}

	public function testWideningIsReportedWhenTheWideningOptionIsOn(): void
	{
		$this->reportAnyTypeWidening = true;

		self::assertSame(
			['02 orisai.nette.latte.varTypeNativeType {varType} for $widened with type int is not subtype of native type 1.'],
			$this->reported(self::WideningFixtureFile),
		);
	}

	// === reportWrongPhpDocTypeInVarType, both states ===

	public function testWrongPhpDocTypeIsSilentWhenThatOptionIsOff(): void
	{
		$this->reportWrongPhpDocType = false;

		self::assertSame([], $this->reported(self::PhpDocTypeFixtureFile));
	}

	public function testWrongPhpDocTypeIsReportedWhenThatOptionIsOn(): void
	{
		$this->reportWrongPhpDocType = true;

		self::assertSame(
			['02 orisai.nette.latte.varTypeType {varType} for $nums with type array<int> is not subtype of type array<string>.'],
			$this->reported(self::PhpDocTypeFixtureFile),
		);
	}

	// === foreach anchors ===

	public function testForeachItemMatchingTheIterableElementTypeIsSilentAndAMismatchIsReported(): void
	{
		self::assertSame(
			['05 orisai.nette.latte.varTypeNativeType {varType} for $bad with type string is not subtype of native type 1|2.'],
			$this->reported(self::ForeachFixtureFile),
		);
	}

	/** With the tag and its anchor on one line the author's assignment, not the injected carrier, is checked. */
	public function testAnAnchorOnTheSameLineAsTheTagIsStillChecked(): void
	{
		self::assertSame(
			['02 orisai.nette.latte.varTypeNativeType {varType} for $x with type string is not subtype of native type 5.'],
			$this->reported(self::SameLineFixtureFile),
		);
	}

	/** Two same-line {varType}s for one variable are each checked against their own declared type, in source order. */
	public function testTwoSameLineRedeclarationsAreEachCheckedAgainstTheirOwnDeclaredType(): void
	{
		self::assertSame(
			['03 orisai.nette.latte.varTypeNativeType {varType} for $x with type int is not subtype of native type string|null.'],
			$this->reported(self::SameLineOrderFixtureFile),
		);
	}

	/**
	 * A {block} on the declaration's line assigns in its own method and is not matched to the main body's {varType}; a
	 * nested {varType} is checked in the block.
	 */
	public function testADeclarationIsNotMatchedAcrossACompiledMethodBoundary(): void
	{
		self::assertSame(
			['03 orisai.nette.latte.varTypeNativeType {varType} for $z with type string is not subtype of native type 1.'],
			$this->reported(self::BlockBoundaryFixtureFile),
		);
	}

	/**
	 * Literal arrays, a created generic object, a declared generic return, an empty array read through a variable, a
	 * constant array of other values and a foreach key, compared without the strict widening check.
	 */
	public function testExpressionShapesAreComparedAsTheirValuesAllow(): void
	{
		$this->reportAnyTypeWidening = false;

		self::assertSame(
			[
				'13 orisai.nette.latte.varTypeNativeType {varType} for $strings with type list<string> is not subtype of native type array{1, 2}.',
				'16 orisai.nette.latte.varTypeNativeType {varType} for $key with type string is not subtype of native type 0|1.',
			],
			$this->reported(self::CheckerFixtureFile),
		);
	}

	/**
	 * @return list<string>
	 */
	private function reported(string $file): array
	{
		return array_map(
			static fn (Error $error): string => sprintf(
				'%02d %s %s',
				$error->getLine() ?? 0,
				(string) $error->getIdentifier(),
				$error->getMessage(),
			),
			$this->gatherAnalyserErrors([$file]),
		);
	}

}
