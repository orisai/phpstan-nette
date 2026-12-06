<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;

// The clone of a value typed as a final class whose constructor attaches a form is proven from the class and its
// ancestors in other files: an edit of an ancestor adding a removal, or of the class dropping `final`, re-analyses the
// clone, and the warm run reports what a cold run reports. A removal in any other analysed file is judged at the end of
// the run from the collected data: adding one makes the finding possible re-analysing only the edited file, removing
// it makes it certain again, with PHPStan reusing the errors of collected-data rules or not; so does a call giving a
// component to an untyped parameter a removal acts on.
final class TypedCloneInvalidationTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/../Fixtures/invalidation.neon';

	private const FINDING = 'TypedConsumer.php:8 :: orisai.nette.forms.cloneNotSupported :: Cloning TypedHolding throws'
		. ' Nette\NotImplementedException: nette/forms does not support cloning a form or container.';

	private const POSSIBLE = 'TypedConsumer.php:8 :: orisai.nette.forms.possiblyCloneNotSupported :: Cloning TypedHolding'
		. ' may throw Nette\NotImplementedException: nette/forms does not support cloning a form or container.';

	public function testAnEditOfTheClassOrAnAncestorChangesTheClonesFinding(): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-inval-typed-clone',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
			)->getConfigPath(),
		);

		try {
			$scenario->write('TypedBase.php', self::base(''));
			$scenario->write('TypedHolding.php', self::holding('final '));
			$scenario->write('TypedConsumer.php', self::consumer());
			self::assertSame(self::FINDING, $scenario->settle()->getErrorText());

			$scenario->write('TypedBase.php', self::base(self::removal()));
			$first = $scenario->run();
			self::assertTrue($first->isCacheRestored(), $first->getDiagnostics());
			$warm = $scenario->settle();
			self::assertSame('(no errors)', $warm->getErrorText());
			self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText());

			$scenario->write('TypedBase.php', self::base(''));
			$warm = $scenario->settle();
			self::assertSame(self::FINDING, $warm->getErrorText());
			self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText());

			$scenario->write('TypedHolding.php', self::holding(''));
			$warm = $scenario->settle();
			self::assertSame('(no errors)', $warm->getErrorText());
			self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @dataProvider provideReuse
	 */
	public function testARemovalInAnotherFileChangesTheFindingWithoutAnalysingTheClone(bool $reuse): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-inval-typed-clone-outside',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				['featureToggles.reuseCollectedDataRuleErrors' => $reuse],
			)->getConfigPath(),
		);

		try {
			$scenario->write('TypedBase.php', self::base(''));
			$scenario->write('TypedHolding.php', self::holding('final '));
			$scenario->write('TypedConsumer.php', self::consumer());
			$scenario->write('TypedOutside.php', self::outside(''));
			self::assertSame(self::FINDING, $scenario->settle()->getErrorText());

			$scenario->write('TypedOutside.php', self::outside('$holding->removeComponent($holding[\'form\']);'));
			$added = $scenario->run();
			self::assertSame(['TypedOutside.php'], $added->getAnalysedFiles(), $added->getDiagnostics());
			self::assertSame(self::POSSIBLE, $added->getErrorText());
			self::assertSame(0, $scenario->run()->getReanalysedFiles());
			self::assertSame(self::POSSIBLE, $scenario->cold()->getErrorText());

			$scenario->write('TypedOutside.php', self::outside(''));
			$removed = $scenario->run();
			self::assertSame(['TypedOutside.php'], $removed->getAnalysedFiles(), $removed->getDiagnostics());
			self::assertSame(self::FINDING, $removed->getErrorText());
			self::assertSame(self::FINDING, $scenario->cold()->getErrorText());

			$scenario->write('TypedOutside.php', self::outside('unset($holding[\'form\']);'));
			self::assertSame(self::POSSIBLE, $scenario->run()->getErrorText());
			$scenario->delete('TypedOutside.php');
			$deleted = $scenario->run();
			self::assertSame([], $deleted->getAnalysedFiles(), $deleted->getDiagnostics());
			self::assertSame(self::FINDING, $deleted->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @dataProvider provideReuse
	 */
	public function testACallGivingAComponentToAnUntypedHelperChangesTheFindingAnalysingOnlyTheCaller(bool $reuse): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-inval-typed-clone-fed',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				['featureToggles.reuseCollectedDataRuleErrors' => $reuse],
			)->getConfigPath(),
		);

		try {
			$scenario->write('TypedBase.php', self::base(''));
			$scenario->write('TypedHolding.php', self::holding('final '));
			$scenario->write('TypedConsumer.php', self::consumer());
			$scenario->write('TypedHelper.php', self::helper());
			$scenario->write('TypedGiver.php', self::giver(''));
			self::assertSame(self::FINDING, $scenario->settle()->getErrorText());

			$scenario->write('TypedGiver.php', self::giver('$helper->drop($holding);'));
			$given = $scenario->run();
			self::assertSame(['TypedGiver.php'], $given->getAnalysedFiles(), $given->getDiagnostics());
			self::assertSame(self::POSSIBLE, $given->getErrorText());
			self::assertSame(0, $scenario->run()->getReanalysedFiles());
			self::assertSame(self::POSSIBLE, $scenario->cold()->getErrorText());

			$scenario->write('TypedGiver.php', self::giver(''));
			$taken = $scenario->run();
			self::assertSame(['TypedGiver.php'], $taken->getAnalysedFiles(), $taken->getDiagnostics());
			self::assertSame(self::FINDING, $taken->getErrorText());
			self::assertSame(self::FINDING, $scenario->cold()->getErrorText());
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

	private static function outside(string $statement): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class TypedOutside
{

	public function drop(TypedHolding \$holding): void
	{
		$statement
	}

}

PHP;
	}

	private static function helper(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class TypedHelper
{

	// @phpstan-ignore missingType.parameter
	public function drop($holder): void
	{
		unset($holder['form']);
	}

}

PHP;
	}

	private static function giver(string $statement): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class TypedGiver
{

	public function give(TypedHolding \$holding, TypedHelper \$helper): void
	{
		$statement
	}

}

PHP;
	}

	private static function removal(): string
	{
		return <<<'PHP'

	public function drop(): void
	{
		unset($this['form']);
	}

PHP;
	}

	private static function base(string $members): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

abstract class TypedBase extends Control
{
$members
}

PHP;
	}

	private static function holding(string $modifier): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

{$modifier}class TypedHolding extends TypedBase
{

	public function __construct()
	{
		\$this->addComponent(new Form(), 'form');
	}

}

PHP;
	}

	private static function consumer(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class TypedConsumer
{

	public function copy(TypedHolding $holding): TypedHolding
	{
		return clone $holding;
	}

}

PHP;
	}

}
