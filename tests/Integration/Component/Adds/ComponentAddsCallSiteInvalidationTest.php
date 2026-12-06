<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;

// An add through an untyped parameter whose method shows no component is what the calls proved to give the parameter a
// component give it, judged at the end of the run from the collected arguments: a call added in another file makes the
// read possible re-analysing only that file, removing it makes the read certain again, with PHPStan reusing the errors
// of collected-data rules or not, and a warm run reports what a cold run reports.
final class ComponentAddsCallSiteInvalidationTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/../Fixtures/invalidation.neon';

	private const CERTAIN = 'ScratchFedPresenter.php:8 :: orisai.nette.component.noSuchComponent :: '
		. "Component 'fed' does not exist on ScratchFedPresenter.";

	private const POSSIBLY = 'ScratchFedPresenter.php:8 :: orisai.nette.component.possiblyNoSuchComponent :: '
		. "Component 'fed' may not exist on ScratchFedPresenter.";

	/**
	 * @dataProvider provideReuse
	 */
	public function testACallGivingAComponentToAnUntypedParameterChangesTheReadAnalysingOnlyTheCaller(bool $reuse): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-adds-call-site',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				['featureToggles.reuseCollectedDataRuleErrors' => $reuse],
			)->getConfigPath(),
		);

		try {
			$scenario->write('ScratchFedPresenter.php', self::presenter());
			$scenario->write('ScratchFedHelper.php', self::helper());
			$scenario->write('ScratchFedGiver.php', self::giver(''));
			self::assertSame(self::CERTAIN, $scenario->settle()->getErrorText());

			$scenario->write('ScratchFedGiver.php', self::giver('$helper->attach($presenter);'));
			$given = $scenario->run();
			self::assertSame(['ScratchFedGiver.php'], $given->getAnalysedFiles(), $given->getDiagnostics());
			self::assertSame(self::POSSIBLY, $given->getErrorText());
			self::assertSame(0, $scenario->run()->getReanalysedFiles());
			self::assertSame(self::POSSIBLY, $scenario->cold()->getErrorText());

			$scenario->write('ScratchFedGiver.php', self::giver(''));
			$taken = $scenario->run();
			self::assertSame(['ScratchFedGiver.php'], $taken->getAnalysedFiles(), $taken->getDiagnostics());
			self::assertSame(self::CERTAIN, $taken->getErrorText());
			self::assertSame(self::CERTAIN, $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return iterable<string, array{bool}>
	 */
	public static function provideReuse(): iterable
	{
		yield 'collected-data rules run' => [false];
		yield 'collected-data rule errors reused' => [true];
	}

	private static function presenter(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchFedPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['fed']->getName();
	}

}

PHP;
	}

	private static function helper(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchFedHelper
{

	private Nette\Application\UI\Control $child;

	public function __construct(Nette\Application\UI\Control $child)
	{
		$this->child = $child;
	}

	// @phpstan-ignore missingType.parameter
	public function attach($parent): void
	{
		$parent['fed'] = $this->child;
	}

}

PHP;
	}

	private static function giver(string $statement): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class ScratchFedGiver
{

	public function give(ScratchFedPresenter \$presenter, ScratchFedHelper \$helper): void
	{
		$statement
	}

}

PHP;
	}

}
