<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function str_replace;
use function strpos;

// A foreach over an array literal of a few items whose body leaves early nowhere and writes neither loop variable runs
// once per item (owner-approved 2026-11-26): what it adds under the item's key or value is added for certain, in the
// component tree and in the traced form shapes. A loop that may stop early, or over more items, adds each name on some
// paths only.
final class LiteralLoopAddsSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('literal-loop-adds');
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
		$this->project->write('src/LoopPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class LoopPresenter extends Nette\Application\UI\Presenter
{

	public function __construct()
	{
		parent::__construct();
		foreach (['first', 'second'] as $name) {
			$this->addComponent(new Control(), $name);
		}

		foreach (['early', 'stopped'] as $name) {
			if ($name === 'stopped') {
				break;
			}

			$this->addComponent(new Control(), $name);
		}
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		foreach (['street' => 'Street', 'city' => 'City'] as $field => $label) {
			$form->addText($field, $label);
		}

		foreach (['zip', 'country'] as $field) {
			$this->addField($form, $field);
		}

		return $form;
	}

	public function actionDefault(): void
	{
		$this['first']->getName();
		$this['second']->getName();
		$this['early']->getName();
		$this['form']['street']->getName();
		$this['form']['city']->getName();
		$this['form']['zip']->getName();
		$this['form']['country']->getName();
	}

	private function addField(Form $form, string $name): void
	{
		$form->addText($name);
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testEachItemOfAnUnrolledLoopIsAddedForCertain(): void
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [
					dirname(__DIR__, 3) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'orisai' => ['trace' => ['packageType' => 'project']],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'orisai.nette.component.') === 0) {
				$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':'
					. $message['line'] . ' ' . $message['message'];
			}
		}

		self::assertSame(
			["LoopPresenter.php:43 Component 'early' may not exist on LoopPresenter."],
			$findings,
		);
	}

}
