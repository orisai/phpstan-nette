<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;

// A clone of `$this` inside a presence check is proven from the class's factory in another file (a trait) and judged at
// the end of the run by every add under the name: an edit of the trait's factory re-analyses the clone, an add in any
// other analysed file re-analyses only that file, with PHPStan reusing the errors of collected-data rules or not, and
// the warm run reports what a cold run reports.
final class GuardedCloneInvalidationTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/../Fixtures/invalidation.neon';

	// A factory returning no component throws (Container::createComponent()), so the check always holds.
	private const CHECK = "GuardedHolding.php:9 :: orisai.nette.component.constantExistenceCheck :: Component 'form' in"
		. " isset() always exists on GuardedHolding.\n";

	private const FINDING = self::CHECK . 'GuardedHolding.php:9 :: orisai.nette.forms.cloneNotSupported :: Cloning GuardedHolding throws'
		. ' Nette\NotImplementedException: nette/forms does not support cloning a form or container.';

	private const POSSIBLE = self::CHECK . 'GuardedHolding.php:9 :: orisai.nette.forms.possiblyCloneNotSupported :: Cloning'
		. ' GuardedHolding may throw Nette\NotImplementedException: nette/forms does not support cloning a form or'
		. ' container.';

	public function testAnEditOfTheFactoryReanalysesTheClone(): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-inval-guarded-clone',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
			)->getConfigPath(),
		);

		try {
			$scenario->write('GuardedFactory.php', self::factory('$this->plain ? new Form() : null'));
			$scenario->write('GuardedHolding.php', self::holding());
			self::assertSame(self::FINDING, $scenario->settle()->getErrorText());

			$scenario->write('GuardedFactory.php', self::factory('$this->plain ? new TextInput() : null'));
			$edited = $scenario->run();
			self::assertSame(
				['GuardedFactory.php', 'GuardedHolding.php'],
				$edited->getAnalysedFiles(),
				$edited->getDiagnostics(),
			);
			self::assertSame(self::POSSIBLE, $edited->getErrorText());
			self::assertSame(self::POSSIBLE, $scenario->cold()->getErrorText());

			$scenario->write('GuardedFactory.php', self::factory('$this->plain ? new Form() : null'));
			$warm = $scenario->settle();
			self::assertSame(self::FINDING, $warm->getErrorText());
			self::assertSame($warm->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @dataProvider provideReuse
	 */
	public function testAnAddInAnotherFileChangesTheFindingWithoutAnalysingTheClone(bool $reuse): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-inval-guarded-clone-outside',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				['featureToggles.reuseCollectedDataRuleErrors' => $reuse],
			)->getConfigPath(),
		);

		try {
			$scenario->write('GuardedFactory.php', self::factory('$this->plain ? new Form() : null'));
			$scenario->write('GuardedHolding.php', self::holding());
			$scenario->write('GuardedOutside.php', self::outside(''));
			self::assertSame(self::FINDING, $scenario->settle()->getErrorText());

			$scenario->write('GuardedOutside.php', self::outside('$holding->addComponent(new TextInput(), \'form\');'));
			$added = $scenario->run();
			self::assertSame(['GuardedOutside.php'], $added->getAnalysedFiles(), $added->getDiagnostics());
			self::assertSame(self::POSSIBLE, $added->getErrorText());
			self::assertSame(0, $scenario->run()->getReanalysedFiles());
			self::assertSame(self::POSSIBLE, $scenario->cold()->getErrorText());

			$scenario->write('GuardedOutside.php', self::outside('$holding->addComponent(new Form(), \'form\');'));
			$form = $scenario->run();
			self::assertSame(['GuardedOutside.php'], $form->getAnalysedFiles(), $form->getDiagnostics());
			self::assertSame(self::FINDING, $form->getErrorText());
			self::assertSame(self::FINDING, $scenario->cold()->getErrorText());

			$scenario->write('GuardedOutside.php', self::outside('$holding->addComponent(new TextInput(), $name);'));
			self::assertSame(self::POSSIBLE, $scenario->run()->getErrorText());
			$scenario->delete('GuardedOutside.php');
			$deleted = $scenario->run();
			self::assertSame([], $deleted->getAnalysedFiles(), $deleted->getDiagnostics());
			self::assertSame(self::FINDING, $deleted->getErrorText());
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

	private static function factory(string $created): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\Forms\Controls\TextInput;
use Nette\Application\UI\Form;
use Nette\ComponentModel\IComponent;

trait GuardedFactory
{

	public bool \$plain = false;

	protected function createComponentForm(): ?IComponent
	{
		return $created;
	}

}

PHP;
	}

	private static function holding(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class GuardedHolding extends Nette\Application\UI\Control
{
	use GuardedFactory;

	public function copy(): void
	{
		if (isset($this['form'])) { $copy = clone $this; }
	}

}

PHP;
	}

	private static function outside(string $statement): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\Forms\Controls\TextInput;
use Nette\Application\UI\Form;

final class GuardedOutside
{

	public function add(GuardedHolding \$holding, string \$name): void
	{
		$statement
	}

}

PHP;
	}

}
