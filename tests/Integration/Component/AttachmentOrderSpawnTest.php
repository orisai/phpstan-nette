<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function explode;
use function sort;
use function str_replace;

// The attachment trace's decisions on a branch (a null check of an object the trace knows exactly, a presence check of
// a name, a guard on a parent) depend on no file analysed before: two controls each holding the other as a child, each
// cloning itself and its peer behind such checks, analysed in one process and by workers with the files in one order
// and in the other, report the same, and so does the warm run after each.
final class AttachmentOrderSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/Fixtures/invalidation.neon';

	private const EXPECTED = [
		// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
		'A/FirstControl.php:21 :: orisai.nette.component.constantExistenceCheck :: Component \'form\' in isset() always exists on FirstControl.',
		'A/FirstControl.php:22 :: orisai.nette.forms.cloneNotSupported :: Cloning FirstControl throws Nette\\NotImplementedException: nette/forms does not support cloning a form or container.',
		'A/FirstControl.php:29 :: notIdentical.alwaysTrue :: Strict comparison using !== between Nette\\Application\\UI\\Form and null will always evaluate to true.',
		'A/FirstControl.php:30 :: orisai.nette.forms.cloneNotSupported :: Cloning FirstControl throws Nette\\NotImplementedException: nette/forms does not support cloning a form or container.',
		'A/FirstControl.php:37 :: notIdentical.alwaysTrue :: Strict comparison using !== between Nette\\Application\\UI\\Form and null will always evaluate to true.',
		'A/FirstControl.php:38 :: orisai.nette.forms.possiblyCloneNotSupported :: Cloning SecondControl may throw Nette\\NotImplementedException: nette/forms does not support cloning a form or container.',
		'A/FirstControl.php:47 :: orisai.nette.forms.possiblyCloneNotSupported :: Cloning FirstControl may throw Nette\\NotImplementedException: nette/forms does not support cloning a form or container.',
		'A/SecondControl.php:21 :: orisai.nette.component.constantExistenceCheck :: Component \'form\' in isset() always exists on SecondControl.',
		'A/SecondControl.php:22 :: orisai.nette.forms.cloneNotSupported :: Cloning SecondControl throws Nette\\NotImplementedException: nette/forms does not support cloning a form or container.',
		'A/SecondControl.php:29 :: notIdentical.alwaysTrue :: Strict comparison using !== between Nette\\Application\\UI\\Form and null will always evaluate to true.',
		'A/SecondControl.php:30 :: orisai.nette.forms.cloneNotSupported :: Cloning SecondControl throws Nette\\NotImplementedException: nette/forms does not support cloning a form or container.',
		'A/SecondControl.php:37 :: notIdentical.alwaysTrue :: Strict comparison using !== between Nette\\Application\\UI\\Form and null will always evaluate to true.',
		'A/SecondControl.php:38 :: orisai.nette.forms.possiblyCloneNotSupported :: Cloning FirstControl may throw Nette\\NotImplementedException: nette/forms does not support cloning a form or container.',
		'A/SecondControl.php:47 :: orisai.nette.forms.possiblyCloneNotSupported :: Cloning SecondControl may throw Nette\\NotImplementedException: nette/forms does not support cloning a form or container.',
		// phpcs:enable SlevomatCodingStandard.Files.LineLength.LineTooLong
	];

	public function testOneProcessAndWorkersInEitherOrderReportTheSame(): void
	{
		$reports = [];
		foreach ([false, true] as $reversed) {
			foreach ([true, false] as $single) {
				$scenario = InvalidationScenario::create(
					dirname(__DIR__, 3),
					'component-attachment-order',
					static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
						self::CONFIG,
						$paths,
						$tmpDir,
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

		$first = $reports['ordered, one process'];
		$expected = [];
		foreach ($reports as $label => $_) {
			$expected[$label] = $first;
		}

		self::assertSame($expected, $reports);
		self::assertSame(self::EXPECTED, $first);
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

	protected function createComponentPeer(): OtherControl
	{
		return new OtherControl();
	}

	protected function createComponentForm(): Form
	{
		return new Form();
	}

	public function checked(): void
	{
		if (isset($this['form'])) {
			$copy = clone $this;
		}
	}

	public function compared(): void
	{
		$form = $this->getComponent('form', false);
		if ($form !== null) {
			$copy = clone $this;
		}
	}

	public function peer(): void
	{
		$peer = $this['peer'];
		if ($peer->getComponent('form', false) !== null) {
			$copy = clone $peer;
		}

		$peer['form']->getPresenter();
	}

	public function parent(Form $form): void
	{
		if ($form->getParent() === $this) {
			$copy = clone $this;
		}
	}

}

PHP);
	}

}
