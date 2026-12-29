<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function array_key_exists;
use function dirname;
use function implode;
use function sort;

/**
 * The Forms half of the cold-vs-warm invalidation matrix: each consumer sits in another file than the method body
 * supplying its field, the edits leaving signatures byte-identical.
 */
abstract class FormsInvalidationMatrixCase extends BaseTestCase
{

	protected const FORM_DUMP_LINE = 12;

	protected const SHARED_DUMP_LINE = 13;

	protected const GRAND_DUMP_LINE = 14;

	protected const TRAIT_DUMP_LINE = 15;

	protected const FACTORY_DUMP_LINE = 16;

	protected const SET_REQUIRED_LINE = 17;

	private const REAL_CONFIG_PATH = __DIR__ . '/../Fixtures/invalidation.neon';

	/** @var array<string, bool|int|string|list<string>> */
	private array $extraParameters = [];

	/**
	 * @param list<array{mutate: callable(InvalidationScenario): mixed, expect: list<string>, maxReanalysed?: int, reanalysed?: list<string>}> $steps
	 * each step's `expect` is the FULL error set the analysis must settle on after its mutation;
	 * `maxReanalysed` bounds the FIRST post-mutation warm run's reanalysed-file count - the inverse
	 * controls' half of the matrix, because a fix that bought cold == warm by invalidating coarsely
	 * blows that bound (or discards the cache outright) while every error-set assertion still passes;
	 * `reanalysed` names the exact, sorted set of files that first warm run must analyse
	 * @param (callable(InvalidationScenario): mixed)|null $extraSeed applied after the standard corpus
	 * @param list<string> $expectedSeedErrors the seeded corpus's own settled error set
	 */
	protected function assertScenario(
		string $name,
		array $steps,
		?callable $extraSeed = null,
		?array $expectedSeedErrors = null
	): void
	{
		$scenario = $this->newScenario($name);

		try {
			$this->seed($scenario);

			if ($extraSeed !== null) {
				$extraSeed($scenario);
			}

			$seeded = $scenario->settle();
			self::assertSame(
				self::errorText($expectedSeedErrors ?? $this->seedErrors()),
				$seeded->getErrorText(),
				'the seeded corpus must reach its stated state before any mutation',
			);

			foreach ($steps as $index => $step) {
				$step['mutate']($scenario);

				$firstWarm = $scenario->run();
				if (array_key_exists('maxReanalysed', $step)) {
					self::assertTrue(
						$firstWarm->isCacheRestored(),
						"step $index: the result cache must still be RESTORED after this edit, not thrown "
						. 'away wholesale: ' . $firstWarm->getDiagnostics(),
					);
					self::assertLessThanOrEqual(
						$step['maxReanalysed'],
						$firstWarm->getReanalysedFiles(),
						"step $index: this edit must stay granular - reanalysing more than "
						. $step['maxReanalysed'] . ' files means agreement was bought by invalidating coarsely: '
						. implode(', ', $firstWarm->getAnalysedFiles()),
					);
				}

				if (array_key_exists('reanalysed', $step)) {
					self::assertTrue(
						$firstWarm->isCacheRestored(),
						"step $index: the result cache must still be RESTORED after this edit: " . $firstWarm->getDiagnostics(),
					);
					self::assertSame(
						$step['reanalysed'],
						$firstWarm->getAnalysedFiles(),
						"step $index: exactly the files depending on the edit must be re-analysed",
					);
				}

				$warm = $scenario->settle();
				$cold = $scenario->cold();

				self::assertSame($warm->getErrorText(), $cold->getErrorText(), "step $index: cold == warm");
				self::assertSame(
					self::errorText($step['expect']),
					$warm->getErrorText(),
					"step $index: the settled state must be the stated one",
				);
			}
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return list<string>
	 */
	protected function seedErrors(): array
	{
		return $this->dumps();
	}

	/**
	 * The five consumer dumps, defaulted to the seeded corpus's answer, so a scenario states only those its edit moves
	 * and still asserts all five.
	 *
	 * @return list<string>
	 */
	protected function dumps(
		string $form = 'ctorField: string, childField: string, pairField: string',
		string $shared = 'ctorField: string, sharedField: string',
		string $grand = 'ctorField: string, grandField: string',
		string $trait = 'ctorField: string, traitField: string',
		string $factory = 'ctorField: string, factoryField: string'
	): array
	{
		return [
			$this->valuesDump(self::FORM_DUMP_LINE, $form),
			$this->valuesDump(self::SHARED_DUMP_LINE, $shared),
			$this->valuesDump(self::GRAND_DUMP_LINE, $grand),
			$this->valuesDump(self::TRAIT_DUMP_LINE, $trait),
			$this->valuesDump(self::FACTORY_DUMP_LINE, $factory),
		];
	}

	protected function valuesDump(int $line, string $shape, string $file = 'ScratchChildControl.php'): string
	{
		return $this->rawDump($line, 'Nette\Utils\ArrayHash{' . $shape . '}', $file);
	}

	/** For the rows whose component stops resolving to a shape at all. */
	protected function rawDump(int $line, string $rendered, string $file = 'ScratchChildControl.php'): string
	{
		return $file . ':' . $line . ' :: orisai.nette.forms.formValuesDump :: ' . $rendered;
	}

	protected function missingComponent(
		string $name,
		bool $certain,
		string $file = 'ScratchChildControl.php',
		int $line = self::SET_REQUIRED_LINE
	): string
	{
		return $file . ':' . $line . ' :: orisai.nette.component.' . ($certain ? 'noSuchComponent' : 'possiblyNoSuchComponent')
			. " :: Form component '" . $name . "' " . ($certain ? 'does not exist.' : 'may not exist.');
	}

	/**
	 * @param bool|int|string|list<string> $value
	 */
	protected function setParameter(string $name, $value): void
	{
		$this->extraParameters[$name] = $value;
	}

	protected function newScenario(string $name): InvalidationScenario
	{
		$projectRoot = dirname(__DIR__, 4);

		return InvalidationScenario::create(
			$projectRoot,
			'forms-inval-' . $name,
			fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::REAL_CONFIG_PATH,
				$paths,
				$tmpDir,
				$this->extraParameters,
			)->getConfigPath(),
		);
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('ScratchSharedMethods.php', $this->sharedMethodsSource());
		$scenario->write('ScratchForm.php', $this->formSource());
		$scenario->write('ScratchFactoryTrait.php', $this->factoryTraitSource());
		$scenario->write('ScratchGrandParentControl.php', $this->grandParentSource());
		$scenario->write('ScratchParentControl.php', $this->parentSource());
		$scenario->write('ScratchFormFactory.php', $this->formFactorySource());
		$scenario->write('ScratchChildControl.php', $this->childSource());
		$scenario->write('ScratchUnrelated.php', $this->unrelatedSource('1'));
	}

	/**
	 * The delegate hop: the factory of $this['factoryMade'] only forwards to this class, a file the consumer never
	 * names.
	 */
	protected function formFactorySource(
		string $body = "\t\t\$form->addText('factoryField');\n",
		string $docBlock = ''
	): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class ScratchFormFactory
{
$docBlock
	public function create(): ScratchForm
	{
		\$form = new ScratchForm();
$body
		return \$form;
	}

}

PHP;
	}

	/**
	 * The shared add*() helper two files away from the consumer; its mutation renames the field, as a retype would move
	 * the declared return type too.
	 */
	protected function sharedMethodsSource(
		string $addedName = '$name',
		string $returnType = ': \Nette\Forms\Controls\TextInput',
		string $docBlock = ''
	): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

trait ScratchSharedMethods
{
$docBlock
	public function addPair(string \$name)$returnType
	{
		return \$this->addText($addedName);
	}

}

PHP;
	}

	protected function formSource(
		string $body = "\t\t\$this->addText('ctorField');\n",
		string $members = ''
	): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

/** @orisai-nette-component-generic */ class ScratchForm extends \Nette\Application\UI\Form
{

	use ScratchSharedMethods;
$members
	public function __construct()
	{
		parent::__construct();
$body	}

}

PHP;
	}

	protected function factoryTraitSource(string $body = "\t\t\$form->addText('traitField');\n"): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

trait ScratchFactoryTrait
{

	protected function createComponentTraitForm(): ScratchForm
	{
		\$form = new ScratchForm();
$body
		return \$form;
	}

}

PHP;
	}

	protected function grandParentSource(string $body = "\t\t\$form->addText('grandField');\n"): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

abstract class ScratchGrandParentControl extends \Nette\Application\UI\Control
{

	protected function createComponentGrand(): ScratchForm
	{
		\$form = new ScratchForm();
$body
		return \$form;
	}

}

PHP;
	}

	protected function parentSource(
		string $body = "\t\t\$form->addText('sharedField');\n",
		string $extraMembers = '',
		string $returnType = ': ScratchForm',
		string $docBlock = ''
	): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

abstract class ScratchParentControl extends ScratchGrandParentControl
{
$extraMembers$docBlock
	protected function createComponentShared()$returnType
	{
		\$form = new ScratchForm();
$body
		return \$form;
	}

}

PHP;
	}

	protected function parentSourceWithoutSharedFactory(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

abstract class ScratchParentControl extends ScratchGrandParentControl
{

}

PHP;
	}

	protected function extraControlSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

final class ScratchExtraControl extends \Nette\Application\UI\Control
{

	public function probe(): void
	{
		dumpFormValues($this['extra']);
	}

	protected function createComponentExtra(): ScratchForm
	{
		$form = new ScratchForm();
		$form->addText('extraField');

		return $form;
	}

}

PHP;
	}

	/** ScratchUnrelated and ScratchExtraControl in one file, the destination of the class-moved row. */
	protected function unrelatedWithExtraControlSource(): string
	{
		// The dump lands on line 20 of this layout.
		return <<<'PHP'
<?php declare(strict_types = 1);

use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

final class ScratchUnrelated
{

	public function value(): int
	{
		return 1;
	}

}

final class ScratchExtraControl extends \Nette\Application\UI\Control
{

	public function probe(): void
	{
		dumpFormValues($this['extra']);
	}

	protected function createComponentExtra(): ScratchForm
	{
		$form = new ScratchForm();
		$form->addText('extraField');

		return $form;
	}

}

PHP;
	}

	protected function childSource(): string
	{
		// probe() stays first: every dump line number is asserted, so a scenario adding a member must not shift them.
		return <<<'PHP'
<?php declare(strict_types = 1);

use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

final class ScratchChildControl extends ScratchParentControl
{

	use ScratchFactoryTrait;

	public function probe(): void
	{
		dumpFormValues($this['form']);
		dumpFormValues($this['shared']);
		dumpFormValues($this['grand']);
		dumpFormValues($this['traitForm']);
		dumpFormValues($this['factoryMade']);
		$this['form']['ctorField']->setRequired();
	}

	protected function createComponentForm(): ScratchForm
	{
		$form = new ScratchForm();
		$form->addText('childField');
		$form->addPair('pairField');

		return $form;
	}

	protected function createComponentFactoryMade(): ScratchForm
	{
		$factory = new ScratchFormFactory();

		return $factory->create();
	}

}

PHP;
	}

	/** Free of every form construct, so no shape is read from it and a body edit here re-analyses nothing else. */
	protected function unrelatedSource(string $returned, string $comment = ''): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class ScratchUnrelated
{
$comment
	public function value(): int
	{
		return $returned;
	}

}

PHP;
	}

	/**
	 * @param list<string> $errors
	 */
	protected static function errorText(array $errors): string
	{
		sort($errors);

		return $errors === [] ? '(no errors)' : implode("\n", $errors);
	}

}
