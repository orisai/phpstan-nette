<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function explode;
use function preg_grep;
use function preg_quote;
use function sort;
use function str_replace;

// No answer depends on which ran first (the owner's ruling of 2026-11-28): one project analysed in one process and by
// several workers, with its files in one order and in the other, reports the same, and so does the warm run after
// each. Two controls each holding the other as a child (`peer`), whose forms' builders read the peer's form
// (`$this['peer']['form']['count']`, typed by the peer's form shape): a cycle of two questions, which form is asked first
// following the file order. Computed first, the asked form would read its peer computed with itself cut, where `count`
// is known; settled, each is computed with the other cut, so `count` is a control of the open form and the write and
// the read in `go()` are of any control value, in every order (a nette/forms line may spell the values differently, all
// variants of a line alike). And a form a handler hands to a helper. Each control renders a template with a variable
// typed by the peer's form, so the render facts reuse an answer of the cycle, computed with the other member cut, on
// every computation: they are computed once, not again and again with no question open (the hang of 2026-11-29).
final class AnswerOrderSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/../../Forms/Fixtures/invalidation.neon';

	private const CYCLE = [
		'A/FirstControl.php:19 :: orisai.nette.forms.possiblyWriteWiderThanRead',
		'A/SecondControl.php:19 :: orisai.nette.forms.possiblyWriteWiderThanRead',
		'A/FirstControl.php:27 :: phpstan.dumpType',
		'A/SecondControl.php:27 :: phpstan.dumpType',
	];

	public function testOneProcessAndWorkersInEitherOrderReportTheSame(): void
	{
		$reports = [];
		foreach ([false, true] as $reversed) {
			foreach ([true, false] as $single) {
				$scenario = InvalidationScenario::create(
					dirname(__DIR__, 4),
					'forms-answer-order',
					static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
						self::CONFIG,
						$paths,
						$tmpDir,
						[
							'orisai.nette.latte.enabled' => true,
							'orisai.nette.latte.discovery.storePath' => $tmpDir . '/discovery',
							'fileExtensions' => ['php', 'latte'],
						],
					)->getConfigPath(),
				);
				if ($single) {
					$scenario->singleProcess();
				}

				try {
					$scenario->write(($reversed ? 'z' : 'a') . '/FirstControl.php', self::control('First', 'Second'));
					$scenario->write(($reversed ? 'z' : 'a') . '/First.latte', "{\$count}\n");
					$scenario->write(($reversed ? 'a' : 'z') . '/SecondControl.php', self::control('Second', 'First'));
					$scenario->write(($reversed ? 'a' : 'z') . '/Second.latte', "{\$count}\n");

					$label = ($reversed ? 'reversed' : 'ordered') . ($single ? ', one process' : ', workers');
					$reports[$label] = self::normalised($scenario->pristine()->getErrorText());
					$reports[$label . ', warm'] = self::normalised($scenario->run()->getErrorText());
				} finally {
					$scenario->cleanup();
				}
			}
		}

		$first = $reports['ordered, one process'];
		$expected = [];
		foreach ($reports as $label => $_) {
			$expected[$label] = $first;
		}

		self::assertSame($expected, $reports);
		foreach (self::CYCLE as $prefix) {
			self::assertCount(1, (array) preg_grep('~^' . preg_quote($prefix, '~') . '( |$)~', $first), $prefix);
		}
	}

	/**
	 * @return list<string>
	 */
	private static function normalised(string $errors): array
	{
		$lines = [];
		foreach (explode("\n", $errors) as $line) {
			if ($line === '' || $line === '(no errors)') {
				continue;
			}

			$lines[] = str_replace(['a/', 'z/'], 'A/', $line);
		}

		sort($lines);

		return $lines;
	}

	private static function control(string $own, string $other): string
	{
		return str_replace(['Own', 'Other'], [$own, $other], <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

final class OwnControl extends Control
{

	protected function createComponentPeer(): OtherControl
	{
		return new OtherControl();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addInteger('count')->setRequired();
		$form->addText('copy')->setDefaultValue($this['peer']['form']['count']->getValue());
		$form->onSuccess[] = [$this, 'saved'];

		return $form;
	}

	public function go(): void
	{
		dumpType($this['peer']['form']['count']->getValue());
	}

	public function render(): void
	{
		$this->template->count = $this['peer']['form']['count']->getValue();
		$this->template->render(__DIR__ . '/Own.latte');
	}

	public function saved(Form $form): void
	{
		$this->store($form);
	}

	private function store(Form $form): void
	{
		$values = $form->getValues();
		$values->count;
		$values->nope;
	}

}

PHP);
	}

}
