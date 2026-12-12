<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\TemplateProperties;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function file_get_contents;
use function implode;
use function in_array;
use function lcfirst;
use function sprintf;
use function str_replace;
use function unserialize;

// A control's $presenter where a local variable is rendered after an attach (TemplatePropertyJudge::attachment(),
// AttachmentFlow; the owner's ruling of 2026-12-12): the render is judged as the render of the value the variable holds
// there, so a `new` object no path attached is rendered outside a presenter certainly - as if an attach of the replaced
// object had never been written - and every way the analysis cannot prove that is possible. Each row is one control
// rendered only by its runner method.
final class TemplatePropertiesReassignmentSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/template-properties.neon';

	private const ROWS = [
		'Lone' => <<<'PHP'
		$control = new LoneControl();
		$control->render();
PHP,
		'Inline' => <<<'PHP'
		(new InlineControl())->render();
PHP,
		'Replaced' => <<<'PHP'
		$control = new ReplacedControl();
		$presenter->addComponent($control, 'replaced');
		$control = new ReplacedControl();
		$control->render();
PHP,
		'BothBranches' => <<<'PHP'
		$control = new BothBranchesControl();
		$presenter->addComponent($control, 'both');
		if ($flag) {
			$control = new BothBranchesControl();
		} else {
			$control = new BothBranchesControl();
		}

		$control->render();
PHP,
		'OneBranch' => <<<'PHP'
		$control = new OneBranchControl();
		$presenter->addComponent($control, 'one');
		if ($flag) {
			$control = new OneBranchControl();
		}

		$control->render();
PHP,
		'Returned' => <<<'PHP'
		$control = new ReturnedControl();
		$presenter->addComponent($control, 'returned');
		$control = $this->make();
		$control->render();
PHP,
		'Passed' => <<<'PHP'
		$control = new PassedControl();
		$presenter->addComponent($control, 'passed');
		$control = $passed;
		$control->render();
PHP,
		'ReattachedEverywhere' => <<<'PHP'
		$control = new ReattachedEverywhereControl();
		$presenter->addComponent($control, 'first');
		$control = new ReattachedEverywhereControl();
		if ($flag) {
			$presenter->addComponent($control, 'second');
		} else {
			$presenter->addComponent($control, 'third');
		}

		$control->render();
PHP,
		'ReattachedSometimes' => <<<'PHP'
		$control = new ReattachedSometimesControl();
		$presenter->addComponent($control, 'first');
		$control = new ReattachedSometimesControl();
		if ($flag) {
			$presenter->addComponent($control, 'second');
		}

		$control->render();
PHP,
		'AttachedSometimes' => <<<'PHP'
		$control = new AttachedSometimesControl();
		if ($flag) {
			$presenter->addComponent($control, 'sometimes');
		}

		$control->render();
PHP,
		'ByReference' => <<<'PHP'
		$control = new ByReferenceControl();
		$presenter->addComponent($control, 'referenced');
		$alias = &$control;
		$alias = new ByReferenceControl();
		$control->render();
PHP,
		'Looped' => <<<'PHP'
		$control = new LoopedControl();
		$presenter->addComponent($control, 'looped');
		foreach ($items as $item) {
			$control = new LoopedControl();
		}

		$control->render();
PHP,
		'PerIteration' => <<<'PHP'
		foreach ($items as $item) {
			$control = new PerIterationControl();
			$control->render();
		}
PHP,
		'ClosureBefore' => <<<'PHP'
		$control = new ClosureBeforeControl();
		$render = function () use ($control): void {
			$control->render();
		};
		$presenter->addComponent($control, 'later');
		$render();
PHP,
		'ClosureAfter' => <<<'PHP'
		$control = new ClosureAfterControl();
		$presenter->addComponent($control, 'earlier');
		$render = function () use ($control): void {
			$control->render();
		};
		$render();
PHP,
		'RenderedThenAttached' => <<<'PHP'
		$control = new RenderedThenAttachedControl();
		$control->render();
		$presenter->addComponent($control, 'after');
PHP,
		'SelfAttaching' => <<<'PHP'
		$control = new SelfAttachingControl($presenter);
		$control->render();
PHP,
	];

	public function testARenderIsJudgedByTheValueTheVariableHoldsThere(): void
	{
		$scenario = self::scenario('template-properties-reassignment');
		try {
			foreach (self::corpus() as $file => $contents) {
				$scenario->write($file, $contents);
			}

			$certain = static fn (string $row): string => sprintf(
				'%1$sControl.php:15 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
				. ' %1$sTemplate::$presenter is not assigned on any render path of %1$sControl.',
				$row,
			);
			$possible = static fn (string $row, int $line = 15): string => sprintf(
				'%1$sControl.php:%2$d :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
				. ' %1$sTemplate::$presenter might not be assigned: render path %1$sControl::render() does not always'
				. ' assign it.',
				$row,
				$line,
			);
			$expected = [
				$possible('AttachedSometimes'),
				$certain('BothBranches'),
				$possible('ByReference'),
				$possible('ClosureBefore'),
				$certain('Inline'),
				$certain('Lone'),
				$possible('Looped'),
				$possible('OneBranch'),
				$possible('Passed'),
				$certain('PerIteration'),
				$possible('ReattachedSometimes'),
				$possible('RenderedThenAttached'),
				$certain('Replaced'),
				$possible('Returned'),
				$possible('SelfAttaching', 20),
				'StoredTemplate.php:10 :: property.uninitialized :: Class StoredTemplate has an uninitialized property'
					. ' $title. Give it default value or assign it in the constructor.',
			];

			$run = $scenario->settle();
			self::assertSame(implode("\n", $expected), $run->getErrorText());
			$tips = [];
			foreach (self::storedFindings($scenario) as $renderer => $findings) {
				foreach ($findings as $finding) {
					if (in_array($renderer, ['LoneControl', 'ReplacedControl', 'OneBranchControl'], true)) {
						$tips[] = $renderer . ' ' . (string) $finding['tip'];
					}
				}
			}

			self::assertSame([
				'LoneControl Runner.php:16 renders LoneControl outside a presenter, where the template factory assigns no'
					. ' $presenter.',
				'OneBranchControl Runner.php:65 renders OneBranchControl outside a presenter, where the template factory'
					. ' assigns no $presenter.',
				'ReplacedControl Runner.php:35 renders ReplacedControl outside a presenter, where the template factory'
					. ' assigns no $presenter.',
			], $tips);
			self::assertSame(0, $scenario->run()->getReanalysedFiles());
			self::assertSame($run->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return array<string, list<array{property: string, tip: string|null}>>
	 */
	private static function storedFindings(InvalidationScenario $scenario): array
	{
		$stored = unserialize(
			(string) file_get_contents($scenario->getTmpDir() . '/discovery/template-properties.ser'),
			['allowed_classes' => false],
		);
		self::assertIsArray($stored);

		/** @var array<string, list<array{property: string, tip: string|null}>> $findings */
		$findings = $stored['answers']['findings'];

		return $findings;
	}

	private static function scenario(string $name): InvalidationScenario
	{
		return InvalidationScenario::create(
			dirname(__DIR__, 4),
			$name,
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				[
					'orisai.nette.latte.discovery.storePath' => $tmpDir . '/discovery',
					'projectType' => 'closed',
					'fileExtensions' => ['php', 'latte'],
				],
			)->getConfigPath(),
		);
	}

	/**
	 * @return array<string, string>
	 */
	private static function corpus(): array
	{
		$corpus = [
			'HostPresenter.php' => self::php(<<<'PHP'
final class HostPresenter extends Presenter
{

}
PHP),
			'StoredControl.php' => self::php(<<<'PHP'
/**
 * @property-read StoredTemplate $template
 */
final class StoredControl extends Control
{

	private ?StoredTemplate $prepared = null;

	public function prepare(): void
	{
		$this->prepared = $this->template;
	}

	public function render(): void
	{
		if ($this->prepared !== null) {
			$this->prepared->render(__DIR__ . '/stored.latte');
		}
	}

}
PHP),
			'StoredTemplate.php' => self::php(<<<'PHP'
final class StoredTemplate extends Template
{

	public string $title;

}
PHP),
			'stored.latte' => "ok\n",
			'StoredPresenter.php' => self::php(<<<'PHP'
final class StoredPresenter extends Presenter
{

	protected function createComponentStored(): StoredControl
	{
		return new StoredControl();
	}

}
PHP),
		];
		$methods = [];
		foreach (self::ROWS as $row => $body) {
			$constructor = $row === 'SelfAttaching' ? <<<'PHP'

	public function __construct(HostPresenter $presenter)
	{
		$presenter->addComponent($this, 'self');
	}

PHP : '';
			$corpus[$row . 'Control.php'] = self::php(
				str_replace(['Row', '#constructor#'], [$row, $constructor], <<<'PHP'
/**
 * @property-read RowTemplate $template
 */
final class RowControl extends Control
{
#constructor#
	public function render(): void
	{
		$this->template->render(__DIR__ . '/Row.latte');
	}

	}
PHP),
			);
			$corpus[$row . 'Template.php'] = self::php(str_replace('Row', $row, <<<'PHP'
final class RowTemplate extends Template
{

	public Presenter $presenter;

}
PHP));
			$corpus[$row . '.latte'] = "ok\n";
			$methods[] = sprintf(
				"\t/**\n\t * @param list<int> \$items\n\t */\n\tpublic function %s(HostPresenter \$presenter, bool \$flag,"
				. " array \$items, PassedControl \$passed): void\n\t{\n%s\n\t}\n",
				lcfirst($row),
				$body,
			);
		}

		$corpus['Runner.php'] = self::php("final class Runner\n{\n\n" . implode("\n", $methods) . <<<'PHP'

	private function make(): ReturnedControl
	{
		return new ReturnedControl();
	}

}
PHP);

		return $corpus;
	}

	private static function php(string $body): string
	{
		return "<?php declare(strict_types = 1);\n\n"
			. "use Nette\\Application\\UI\\Control;\nuse Nette\\Application\\UI\\Presenter;\n"
			. "use Nette\\Bridges\\ApplicationLatte\\Template;\n\n" . $body . "\n";
	}

}
