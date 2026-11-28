<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function array_values;
use function dirname;
use function explode;
use function preg_grep;

// A template pairing the form asks for it before the class's own file is analysed, and the form's trace types the
// closure registered on onSuccess by a scope pass whose `$form->getValues()` asks for the same form again: that ask is
// cut short. On a first run, with no stored scope pass, the cut answer was kept for the rest of the process, so the
// write of an int into the hidden field read nothing back; a cold run, reading the stored pass, reported it.
final class FirstRunDeterminismSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/../../Forms/Fixtures/invalidation.neon';

	private const FINDING = "z/PickControl.php:20 :: orisai.nette.forms.writeWiderThanRead :: Form field 'page'"
		. ' (Nette\\Forms\\Controls\\HiddenField) reads int back as written, which its read type does not allow.';

	public function testAFirstRunReportsWhatAColdAndAWarmRunReport(): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'forms-first-run',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				[
					'fileExtensions' => ['php', 'latte'],
					'orisai.nette.latte.enabled' => true,
				],
			)->getConfigPath(),
		)->singleProcess();

		try {
			$scenario->write('a/pick.latte', self::template());
			$scenario->write('z/PickControl.php', self::control());

			$first = $scenario->pristine()->getErrorText();
			$cold = $scenario->cold()->getErrorText();
			$warm = $scenario->run()->getErrorText();

			self::assertSame([self::FINDING], self::writes($first));
			self::assertSame($first, $cold);
			self::assertSame($first, $warm);
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return list<string>
	 */
	private static function writes(string $errors): array
	{
		return array_values((array) preg_grep('~WiderThanRead~', explode("\n", $errors)));
	}

	private static function template(): string
	{
		return <<<'LATTE'
{form pickForm}
	<input n:name="name">
	<input n:name="page">
{/form}

LATTE;
	}

	private static function control(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

function firstRunMessage(string $message): string
{
	return $message;
}

final class PickControl extends Control
{

	/** @var int */
	private $page = 1;

	public function handleLoad(int $p): void
	{
		$this->page = $p;
		$this['pickForm']->setDefaults(['page' => $p]);
	}

	protected function createComponentPickForm(): Form
	{
		$form = new Form();
		$form->addText('name')->setRequired(firstRunMessage('Fill'));
		$form->addHidden('page', $this->page);
		$form->onSuccess[] = function (Form $form): void {
			$values = $form->getValues();
			$this->page = (int) $values->page;
		};

		return $form;
	}

	public function render(): void
	{
		$this->template->render(__DIR__ . '/../a/pick.latte');
	}

}

PHP;
	}

}
