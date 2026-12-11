<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use function dirname;
use function explode;
use function preg_match;
use function sort;
use function str_replace;
use function strlen;
use function substr;

// The forms, tree and Latte traces follow a helper of a non-final class as final where no scanned subclass of the closed
// project overrides it, read `static::NAME` as the class's own constant where no scanned subclass may redeclare it, and
// prove a constructor ran as written and a protected property written by the class alone where nothing extends it;
// their answers are kept across runs (FormShapeCache, ChildAnswerStore, PhpFactsCache). The stored answer carries the
// class hierarchy value it rests on: a subclass (overriding the helper, redeclaring the constant), added in a new file
// nothing else names, re-analyses the reader and the new file on the next warm run, and the reader is told what a cold
// run tells; deleting it turns the finding back; an edit of an unrelated file re-analyses that file alone. The same holds
// for an abstract class (answered from its subclasses: the only one adding the child, the finding goes), for a test double (counted) and, for a subclass not redeclaring
// the constant or calling the parent's constructor, with the finding kept.
final class ClosedProjectStoresInvalidationTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/closed-project.neon';

	private const LATTE_CONFIG = __DIR__ . '/../../Latte/Integration/Fixtures/integration.neon';

	/**
	 * @return iterable<string, array{string, bool}>
	 */
	public static function provideStores(): iterable
	{
		foreach (['forms', 'tree', 'latte', 'forms static', 'tree static', 'clone', 'forms property'] as $store) {
			yield $store . ', forked workers' => [$store, false];
			yield $store . ', spawned workers' => [$store, true];
		}

		foreach (
			['forms abstract', 'tree abstract', 'forms static kept', 'clone kept', 'forms double', 'tree double', 'latte double']
			as $store
		) {
			yield $store . ', forked workers' => [$store, false];
		}
	}

	/**
	 * @dataProvider provideStores
	 */
	public function testANewOverrideReanalysesTheReaderAndInvalidatesTheStoredAnswer(string $store, bool $spawned): void
	{
		$scenario = $this->scenario($store);
		if ($spawned) {
			$scenario->spawnWorkers();
		}

		[$readers, $certain, $possible] = self::expectations($store);
		try {
			$this->seed($scenario, $store);
			$first = $scenario->settle();
			self::assertSame($certain, self::findings($first), $first->getErrorText());

			$warm = $scenario->run();
			self::assertSame(0, $warm->getReanalysedFiles(), $warm->getDiagnostics());

			$file = self::isDouble($store) ? 'tests/HolderTest.php' : 'Overriding.php';
			$scenario->write($file, self::overriding($store));
			$added = $scenario->run();
			self::assertSame(
				self::sorted([...$readers, $file]),
				$added->getAnalysedFiles(),
				$added->getDiagnostics(),
			);
			$settled = $scenario->settle();
			self::assertSame($possible, self::findings($settled), $settled->getErrorText());
			self::assertSame(self::findings($settled), self::findings($scenario->cold()));

			$scenario->delete($file);
			$removed = $scenario->run();
			self::assertSame($readers, $removed->getAnalysedFiles(), $removed->getDiagnostics());
			$settled = $scenario->settle();
			self::assertSame($certain, self::findings($settled), $settled->getErrorText());
			self::assertSame(self::findings($settled), self::findings($scenario->cold()));

			$scenario->write('Unrelated.php', self::unrelated('2'));
			$edited = $scenario->run();
			self::assertSame(['Unrelated.php'], $edited->getAnalysedFiles(), $edited->getDiagnostics());
			self::assertSame($certain, self::findings($edited));
		} finally {
			$scenario->cleanup();
		}
	}

	private static function isDouble(string $store): bool
	{
		return substr($store, -strlen(' double')) === ' double';
	}

	// The store a variant seeds and expects as: an abstract Holder as the plain one, a test double and a subclass not
	// redeclaring the constant as the overriding one.
	private static function base(string $store): string
	{
		return str_replace([' abstract', ' double', ' kept'], '', $store);
	}

	private function scenario(string $store): InvalidationScenario
	{
		if (self::base($store) === 'latte') {
			return InvalidationScenario::create(
				dirname(__DIR__, 4),
				'closed-stores-latte',
				static fn (array $paths, string $tmpDir): string => LattePhpstanConfig::create(
					self::LATTE_CONFIG,
					$paths,
					$tmpDir,
					[
						'projectType' => 'closed',
						'orisai.trace.testPaths' => [$paths[0] . '/tests'],
						'orisai.nette.latte.discovery.enabled' => true,
						'orisai.nette.latte.discovery.storePath' => dirname($paths[0]) . '/discovery',
					],
				)->getConfigPath(),
			);
		}

		return InvalidationScenario::create(
			dirname(__DIR__, 4),
			'closed-stores-' . str_replace(' ', '-', $store),
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				['orisai.trace.testPaths' => [$paths[0] . '/tests']],
			)->getConfigPath(),
		);
	}

	private function seed(InvalidationScenario $scenario, string $store): void
	{
		$this->seedBase($scenario, self::base($store));
		if (substr($store, -strlen(' abstract')) === ' abstract') {
			$holder = $scenario->getSourceDir() . '/Holder.php';
			FileSystem::write(
				$holder,
				str_replace("\nclass Holder ", "\nabstract class Holder ", FileSystem::read($holder)),
			);
		}
	}

	private function seedBase(InvalidationScenario $scenario, string $store): void
	{
		$scenario->write('tests/.keep', '');
		$scenario->write('Unrelated.php', self::unrelated('1'));
		if ($store === 'forms property') {
			$scenario->write('Holder.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

class Holder extends Control
{

	protected Form $form;

	public function __construct()
	{
		$this->form = new Form();
		$this->form->addText('name');
	}

	public function handleRead(): void
	{
		$this->form['other']->getName();
	}

}

PHP);

			return;
		}

		if ($store === 'clone') {
			$scenario->write('Holder.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

class Holder extends Control
{

	public function __construct()
	{
		$this->addComponent(new Form(), 'form');
	}

	public function copy(Holder $holder): void
	{
		$copy = clone $holder;
	}

}

PHP);

			return;
		}

		if ($store === 'forms static') {
			$scenario->write('Holder.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

class Holder extends Control
{

	protected const NAME = 'name';

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText(static::NAME);

		return $form;
	}

	public function handleRead(): void
	{
		$this['form']['other']->getName();
	}

}

PHP);

			return;
		}

		if ($store === 'tree static') {
			$scenario->write('Holder.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class Holder extends Control
{

	protected const NAME = 'name';

	public function __construct()
	{
		$this->addComponent(new Nette\Forms\Form(), static::NAME);
	}

	public function handleRead(): void
	{
		$this->getComponent('missing')->getName();
	}

}

PHP);

			return;
		}

		if ($store === 'forms') {
			$scenario->write('Holder.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

class Holder extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$this->addFields($form);

		return $form;
	}

	protected function addFields(Form $form): void
	{
		$form->addText('name');
	}

	public function handleRead(): void
	{
		$this['form']['other']->getName();
	}

}

PHP);

			return;
		}

		if ($store === 'tree') {
			$scenario->write('Holder.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class Holder extends Control
{

	public function __construct()
	{
		$this->prepare();
	}

	protected function prepare(): void
	{
	}

	public function handleRead(): void
	{
		$this->getComponent('missing')->getName();
	}

}

PHP);

			return;
		}

		$scenario->write('Holder.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
class Holder extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->prepare();
		$this->template->title = 'x';
		$this->template->render(__DIR__ . '/card.latte');
	}

	protected function prepare(): void
	{
	}

}

PHP);
		$scenario->write('card.latte', "{\$title}\n{\$badge}\n");
		DiscoveryStore::bootstrap(
			$scenario->getScratchDir() . '/discovery',
			[$scenario->projectRelative('card.latte')],
		);
	}

	// The files reading the stored answer, the findings with the helper final and with it overridden.

	/**
	 * @return array{list<string>, list<string>, list<string>}
	 */
	private static function expectations(string $store): array
	{
		if ($store === 'forms static kept' || $store === 'clone kept') {
			[$readers, $certain] = self::expectations(self::base($store));

			return [$readers, $certain, $certain];
		}

		if ($store === 'forms abstract' || $store === 'tree abstract') {
			// Every object of the abstract class is one of its concrete subclasses, the override adding the child
			// (design-rulings.md 2026-12-08, row 6).
			[$readers, $certain] = self::expectations(self::base($store));

			return [$readers, $certain, []];
		}

		if ($store === 'latte double') {
			[$readers, $certain] = self::expectations('latte');

			return [
				$readers,
				$certain,
				[
					'card.latte:2 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $badge might not be defined. |'
					. ' Its renderer Holder hands itself to code the trace does not read in Holder::render(), so the'
					. ' variables of this template are not known completely.',
				],
			];
		}

		$store = self::base($store);
		if ($store === 'forms property') {
			return [
				['Holder.php'],
				['Holder.php:19 :: orisai.nette.component.noSuchComponent :: Form component \'other\' does not exist.'],
				['Holder.php:19 :: orisai.nette.component.possiblyNoSuchComponent :: Form component \'other\' may not exist.'],
			];
		}

		if ($store === 'clone') {
			return [
				['Holder.php'],
				[
					'Holder.php:16 :: orisai.nette.forms.cloneNotSupported :: Cloning Holder throws'
					. ' Nette\\NotImplementedException: nette/forms does not support cloning a form or container.',
				],
				[],
			];
		}

		if ($store === 'forms static') {
			return [
				['Holder.php'],
				['Holder.php:21 :: orisai.nette.component.noSuchComponent :: Form component \'other\' does not exist.'],
				['Holder.php:21 :: orisai.nette.component.possiblyNoSuchComponent :: Form component \'other\' may not exist.'],
			];
		}

		if ($store === 'tree static') {
			return [
				['Holder.php'],
				['Holder.php:17 :: orisai.nette.component.noSuchComponent :: Component \'missing\' does not exist on Holder.'],
				['Holder.php:17 :: orisai.nette.component.possiblyNoSuchComponent :: Component \'missing\' may not exist on Holder.'],
			];
		}

		if ($store === 'forms') {
			return [
				['Holder.php'],
				['Holder.php:24 :: orisai.nette.component.noSuchComponent :: Form component \'other\' does not exist.'],
				['Holder.php:24 :: orisai.nette.component.possiblyNoSuchComponent :: Form component \'other\' may not exist.'],
			];
		}

		if ($store === 'tree') {
			return [
				['Holder.php'],
				['Holder.php:19 :: orisai.nette.component.noSuchComponent :: Component \'missing\' does not exist on Holder.'],
				['Holder.php:19 :: orisai.nette.component.possiblyNoSuchComponent :: Component \'missing\' may not exist on Holder.'],
			];
		}

		// The renderer reads its own render facts too.
		return [
			['Holder.php', 'card.latte'],
			['card.latte:2 :: variable.undefined :: Undefined variable: $badge'],
			[
				'card.latte:2 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $badge might not be defined. |'
				. ' Holder::render() assigns it on some of its renders reaching this template only.',
			],
		];
	}

	private static function overriding(string $store): string
	{
		if (self::isDouble($store)) {
			return <<<'PHP'
<?php declare(strict_types = 1);

final class HolderTest extends PHPUnit\Framework\TestCase
{

	public function testIt(): void
	{
		$this->createMock(Holder::class);
	}

}

PHP;
		}

		if ($store === 'forms static kept') {
			return <<<'PHP'
<?php declare(strict_types = 1);

final class Overriding extends Holder
{

}

PHP;
		}

		if ($store === 'clone kept') {
			return <<<'PHP'
<?php declare(strict_types = 1);

final class Overriding extends Holder
{

	public function __construct()
	{
		parent::__construct();
	}

}

PHP;
		}

		$store = self::base($store);
		if ($store === 'clone') {
			return <<<'PHP'
<?php declare(strict_types = 1);

final class Overriding extends Holder
{

	// @phpstan-ignore constructor.missingParentCall
	public function __construct()
	{
	}

}

PHP;
		}

		if ($store === 'forms property') {
			return <<<'PHP'
<?php declare(strict_types = 1);

final class Overriding extends Holder
{

	public function handleTouch(): void
	{
		$this->form->addText('other');
	}

}

PHP;
		}

		if ($store === 'forms static' || $store === 'tree static') {
			$name = $store === 'forms static' ? 'other' : 'missing';

			return <<<PHP
<?php declare(strict_types = 1);

final class Overriding extends Holder
{

	protected const NAME = '{$name}';

}

PHP;
		}

		if ($store === 'forms') {
			return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

final class Overriding extends Holder
{

	protected function addFields(Form $form): void
	{
		$form->addText('other');
	}

}

PHP;
		}

		if ($store === 'tree') {
			return <<<'PHP'
<?php declare(strict_types = 1);

final class Overriding extends Holder
{

	protected function prepare(): void
	{
		$this->addComponent(new Nette\Forms\Form(), 'missing');
	}

}

PHP;
		}

		return <<<'PHP'
<?php declare(strict_types = 1);

final class Overriding extends Holder
{

	protected function prepare(): void
	{
		$this->template->badge = 1;
	}

}

PHP;
	}

	/**
	 * @return list<string>
	 */
	private static function findings(AnalysisRun $run): array
	{
		$findings = [];
		foreach (explode("\n", $run->getErrorText()) as $line) {
			if (
				$line !== ''
				&& $line !== '(no errors)'
				&& preg_match('~' . HierarchyStatsRule::PREFIX . '\||shipmonk\.deadMethod~', $line) !== 1
			) {
				$findings[] = $line;
			}
		}

		return $findings;
	}

	/**
	 * @param list<string> $files
	 * @return list<string>
	 */
	private static function sorted(array $files): array
	{
		sort($files);

		return $files;
	}

	private static function unrelated(string $value): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class Unrelated
{

	public function value(): int
	{
		return $value;
	}

}

PHP;
	}

}
