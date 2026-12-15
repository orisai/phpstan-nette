<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use OriPhpstan\Nette\Latte\Rule\LatteDiagnosticRule;
use OriPhpstan\Nette\Latte\Runtime\Diag;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

/**
 * @extends RuleTestCase<LatteDiagnosticRule>
 */
final class LatteDiagnosticRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const FixtureFile = __DIR__ . '/../Fixtures/Rule/diag.php';

	private const InvalidFixtureFile = __DIR__ . '/../Fixtures/Rule/diag-invalid.php';

	private const TipFixtureFile = __DIR__ . '/../Fixtures/Rule/diag-tip.php';

	private const NonConstantTipFixtureFile = __DIR__ . '/../Fixtures/Rule/diag-nonconstant-tip.php';

	private const ShapesFixtureFile = __DIR__ . '/../Fixtures/Rule/diag-shapes.php';

	protected function getRule(): Rule
	{
		return new LatteDiagnosticRule(TestGuard::latte());
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-test.neon'];
	}

	public function testReportsUnknownMacroDiagnostic(): void
	{
		$this->analyse(
			[self::FixtureFile],
			[
				["Unknown Latte macro or attribute 'g_'.", 7],
			],
		);
	}

	public function testReportedErrorCarriesTheDiagnosticIdentifier(): void
	{
		$errors = $this->gatherAnalyserErrors([self::FixtureFile]);

		self::assertCount(1, $errors);
		self::assertSame('orisai.nette.latte.unknownMacro', $errors[0]->getIdentifier());
	}

	public function testReportsInternalErrorForNonConstantArgs(): void
	{
		$this->analyse(
			[self::InvalidFixtureFile],
			[
				[
					Diag::class . '::report() called with non-constant arguments; the Latte analysis pipeline '
					. 'must always materialize literal-string identifier/message pairs.',
					12,
				],
			],
		);
	}

	/** Another class's report() is no diagnostic; a call of the wrong arity or with a named argument is an internal error. */
	public function testReportCallsOfAnotherShapeAreNoDiagnostic(): void
	{
		$internalError = Diag::class . '::report() called with non-constant arguments; the Latte analysis pipeline '
			. 'must always materialize literal-string identifier/message pairs.';

		$this->analyse(
			[self::ShapesFixtureFile],
			[
				[$internalError, 17],
				[$internalError, 18],
			],
		);
	}

	public function testInternalErrorCarriesTheInternalErrorIdentifier(): void
	{
		$errors = $this->gatherAnalyserErrors([self::InvalidFixtureFile]);

		self::assertCount(1, $errors);
		self::assertSame('orisai.nette.latte.internalError', $errors[0]->getIdentifier());
	}

	/** The optional third argument carries a Diagnostic's tip through the materialized report call. */
	public function testTipArgumentReachesTheReportedError(): void
	{
		$errors = $this->gatherAnalyserErrors([self::TipFixtureFile]);

		self::assertCount(1, $errors);
		self::assertSame('orisai.nette.latte.orphanTemplate', $errors[0]->getIdentifier());
		self::assertSame(
			'Included only from templates that are themselves unreachable: dead.latte.',
			$errors[0]->getTip(),
		);
	}

	public function testNonConstantTipIsAnInternalError(): void
	{
		$errors = $this->gatherAnalyserErrors([self::NonConstantTipFixtureFile]);

		self::assertCount(1, $errors);
		self::assertSame('orisai.nette.latte.internalError', $errors[0]->getIdentifier());
	}

	/** No reported error carries a fix payload: an auto-fix of an orphan finding would delete rendered files. */
	public function testReportedErrorsCarryNoFixPayload(): void
	{
		foreach ([self::FixtureFile, self::TipFixtureFile] as $file) {
			$errors = $this->gatherAnalyserErrors([$file]);
			self::assertCount(1, $errors, $file);

			foreach ($errors as $error) {
				self::assertSame([], $error->getFixedErrorDiffs(), $file);
			}
		}
	}

}
