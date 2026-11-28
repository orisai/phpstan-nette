<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function explode;
use function sort;
use function str_replace;

// No answer depends on which ran first (the owner's ruling of 2026-11-28): one project analysed in one process and by
// several workers, with its files in one order and in the other, reports the same, and so does the warm run after
// each. Two forms whose builders read each other's field (a cycle of two questions) and a form a handler hands to a
// helper; which form is asked first follows the file order.
final class AnswerOrderSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/../../Forms/Fixtures/invalidation.neon';

	private const EXPECTED = [
		// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
		'A/FirstControl.php:20 :: orisai.nette.forms.possiblyWriteWiderThanRead :: Form field \'copy\' (Nette\\Forms\\Controls\\TextInput) reads bool|float|int|string|Stringable back as written, which its read type may not allow.',
		'A/FirstControl.php:34 :: expr.resultUnused :: Expression "$values->count" on a separate line does not do anything.',
		'A/FirstControl.php:35 :: expr.resultUnused :: Expression "$values->nope" on a separate line does not do anything.',
		'A/FirstControl.php:35 :: orisai.nette.forms.missingValue :: Form field \'nope\' is missing from the values: reading it warns and gives null.',
		'A/SecondControl.php:20 :: orisai.nette.forms.possiblyWriteWiderThanRead :: Form field \'copy\' (Nette\\Forms\\Controls\\TextInput) reads bool|float|int|string|Stringable back as written, which its read type may not allow.',
		'A/SecondControl.php:34 :: expr.resultUnused :: Expression "$values->count" on a separate line does not do anything.',
		'A/SecondControl.php:35 :: expr.resultUnused :: Expression "$values->nope" on a separate line does not do anything.',
		'A/SecondControl.php:35 :: orisai.nette.forms.missingValue :: Form field \'nope\' is missing from the values: reading it warns and gives null.',
		// phpcs:enable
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
						[],
					)->getConfigPath(),
				);
				if ($single) {
					$scenario->singleProcess();
				}

				try {
					$scenario->write(($reversed ? 'z' : 'a') . '/FirstControl.php', self::control('First', 'Second'));
					$scenario->write(($reversed ? 'a' : 'z') . '/SecondControl.php', self::control('Second', 'First'));

					$label = ($reversed ? 'reversed' : 'ordered') . ($single ? ', one process' : ', workers');
					$reports[$label] = self::normalised($scenario->pristine()->getErrorText());
					$reports[$label . ', warm'] = self::normalised($scenario->run()->getErrorText());
				} finally {
					$scenario->cleanup();
				}
			}
		}

		$expected = [];
		foreach ($reports as $label => $_) {
			$expected[$label] = self::EXPECTED;
		}

		self::assertSame($expected, $reports);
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

final class OwnControl extends Control
{

	private OtherControl $other;

	public function __construct(OtherControl $other)
	{
		$this->other = $other;
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addInteger('count')->setRequired();
		$form->addText('copy')->setDefaultValue($this->other['form']['count']->getValue());
		$form->onSuccess[] = [$this, 'saved'];

		return $form;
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
