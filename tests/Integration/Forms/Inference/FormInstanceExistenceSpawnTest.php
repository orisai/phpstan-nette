<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function str_replace;
use function strpos;

// A read of a form child whose instance the analysis knows (`$this['form']['x']`, a handler a factory registers) and
// whose shape lacks the name is judged at the end of the run by what first-party code may add to that instance
// (rulings R1–R3 of 2026-11-26): an `add*()` call, an element write or a hand-over reaching it is a reason, one made to
// another presenter's form or in a method nothing calls is not. A run of the reading file alone stays possible.
final class FormInstanceExistenceSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('form-instance-existence');
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	foreach (glob(__DIR__ . '/*.php') as $file) {
		if (basename($file) !== 'autoload.php') {
			require_once $file;
		}
	}
});

PHP);
		$this->project->write('src/ReaderPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;
use Nette\Forms\Controls\TextInput;

final class ReaderPresenter extends Nette\Application\UI\Presenter
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('a');
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	public function actionDefault(): void
	{
		$this['form']['a']->getName();
		$this['form']['nope']->getName();
		$this['form']['late']->getName();
		$this['form']['filled']->getName();
		$this['form']['dead']->getName();
		$this['form']['other']->getName();
		$this['form']['street']->getName();
		$this['form']['written']->getName();
	}

	public function renderDefault(): void
	{
		$this->getTemplate()->setFile(__DIR__ . '/reader.latte');
	}

	public function handleLate(): void
	{
		$this['form']->addText('late');
	}

	public function handleFill(): void
	{
		$this->fill($this['form']);
	}

	public function handleWrite(): void
	{
		$this['form']['written'] = new TextInput();
	}

	public function succeeded(Form $form): void
	{
		$form['a']->getName();
		$form['nope']->getName();
		$form['filled']->getName();
	}

	private function fill(Form $form): void
	{
		$form->addText('filled');
	}

	private function unused(Form $form): void
	{
		$form->addText('dead');
	}

}

PHP);
		$this->project->write('src/OtherPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OtherPresenter extends Nette\Application\UI\Presenter
{

	protected function createComponentForm(): AddressForm
	{
		$form = new AddressForm();
		$form->addAddress('street');

		return $form;
	}

	public function handleOther(): void
	{
		$this['form']->addText('other');
	}

	public function actionDefault(): void
	{
		$this['form']['street']->getName();
		$this['form']['nope']->getName();
	}

}

PHP);
		$this->project->write('src/AddressForm.php', <<<'PHP'
<?php declare(strict_types = 1);

class AddressForm extends Nette\Application\UI\Form
{

	public function addAddress(string $name): Nette\Forms\Controls\TextInput
	{
		return $this->addText($name);
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testEachFormIsJudgedByWhatMayReachIt(): void
	{
		$certain = static fn (string $file, int $line, string $name): string => "$file:$line Form component '$name'"
			. ' does not exist. | ';
		$possibly = static fn (int $line, string $name, string $reasons): string => "ReaderPresenter.php:$line Form"
			. " component '$name' may not exist. | Code outside the method building the form may add it: $reasons. Check"
			. ' it with isset() or getComponent($name, false) first.';
		self::assertSame(
			[
				$certain('OtherPresenter.php', 22, 'nope'),
				$certain('ReaderPresenter.php', 21, 'nope'),
				'ReaderPresenter.php:22 Form component \'late\' may not exist. | The form holds it on some paths only.'
					. ' Check it with isset() or getComponent($name, false) first.',
				$possibly(23, 'filled', 'ReaderPresenter::fill() adds it'),
				$certain('ReaderPresenter.php', 24, 'dead'),
				$certain('ReaderPresenter.php', 25, 'other'),
				$certain('ReaderPresenter.php', 26, 'street'),
				$possibly(27, 'written', 'ReaderPresenter::handleWrite() adds it'),
				$certain('ReaderPresenter.php', 53, 'nope'),
				$possibly(54, 'filled', 'ReaderPresenter::fill() adds it'),
			],
			$this->findings([]),
		);

		// Per class: another presenter's add and a method nothing calls count.
		self::assertSame(
			[
				$certain('ReaderPresenter.php', 21, 'nope'),
				'ReaderPresenter.php:22 Form component \'late\' may not exist. | The form holds it on some paths only.'
					. ' Check it with isset() or getComponent($name, false) first.',
				$possibly(23, 'filled', 'ReaderPresenter::fill() adds it'),
				$possibly(24, 'dead', 'ReaderPresenter::unused() adds it'),
				$possibly(25, 'other', 'OtherPresenter::handleOther() adds it'),
				$certain('ReaderPresenter.php', 26, 'street'),
				$possibly(27, 'written', 'ReaderPresenter::handleWrite() adds it'),
				$certain('ReaderPresenter.php', 53, 'nope'),
				$possibly(54, 'filled', 'ReaderPresenter::fill() adds it'),
			],
			$this->findings([$this->project->path('src/ReaderPresenter.php')]),
		);
	}

	// `{input x}` in `{form form}` of a renderer is judged by what may be added to that renderer's form.
	public function testATemplateReadIsJudgedByWhatMayReachTheRenderersForm(): void
	{
		$this->project->write(
			'src/reader.latte',
			"{form form}\n{input a}\n{input nope}\n{input filled}\n{input written}\n{input other}\n{/form}\n",
		);
		$findings = [];
		foreach ($this->findings([], true) as $finding) {
			if (strpos($finding, 'reader.latte') === 0) {
				$findings[] = $finding;
			}
		}

		self::assertSame(
			[
				"reader.latte:3 Control 'nope' does not exist on form 'form' (ReaderPresenter).",
				"reader.latte:6 Control 'other' does not exist on form 'form' (ReaderPresenter).",
			],
			$findings,
		);
	}

	/**
	 * @param list<string> $only
	 * @return list<string>
	 */
	private function findings(array $only, bool $latte = false): array
	{
		$latteParameters = $latte
			? [
				'enabled' => true,
				'discovery' => ['enabled' => true, 'storePath' => $this->project->path('discovery')],
				'firstPartyPaths' => [$this->project->path('src')],
			]
			: [];
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => $latte ? ['php', 'latte'] : ['php'],
				'bootstrapFiles' => [
					dirname(__DIR__, 4) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'orisai' => ['nette' => ['packageType' => 'project'] + ($latte ? ['latte' => $latteParameters] : [])],
			],
			['src'],
			[],
			$only,
		);
		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'orisai.nette.latteForms.') === 0) {
				$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':'
					. $message['line'] . ' ' . $message['message'];
			} elseif (strpos((string) $message['identifier'], 'orisai.nette.component.') === 0) {
				$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':'
					. $message['line'] . ' ' . $message['message'] . ' | '
					. $this->project->tipOf($message['file'], $message['line'], $message['message']);
			}
		}

		return $findings;
	}

}
