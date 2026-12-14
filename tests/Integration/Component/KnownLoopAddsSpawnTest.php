<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function str_replace;
use function strpos;

// A foreach over an array known item by item (a local holding an array literal, a class constant) runs its body once per
// item, so each key or value it adds exists for certain, and nothing else: a read of a name the array lacks is certainly
// missing. A body that may skip an item adds each name on some paths only.
final class KnownLoopAddsSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('known-loop-adds');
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
		$this->project->write('src/KnownLoopPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class KnownLoopPresenter extends Nette\Application\UI\Presenter
{

	private const PANELS = ['left' => 'Left', 'right' => 'Right'];

	public function __construct()
	{
		parent::__construct();
		$names = ['first', 'second'];
		foreach ($names as $name) {
			$this->addComponent(new Control(), $name);
		}

		foreach (self::PANELS as $panel => $label) {
			$this->addComponent(new Control(), $panel);
		}
	}

	public function actionDefault(): void
	{
		$this['first']->getName();
		$this['right']->getName();
		$this['nope']->getName();
	}

}

PHP);
		$this->project->write('src/SkippedLoopPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class SkippedLoopPresenter extends Nette\Application\UI\Presenter
{

	public function __construct(bool $flag)
	{
		parent::__construct();
		foreach (['third', 'fourth'] as $name) {
			if ($flag) {
				continue;
			}

			$this->addComponent(new Control(), $name);
		}
	}

	public function actionDefault(): void
	{
		$this['third']->getName();
		$this['nope']->getName();
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testEachKeyOfAKnownArrayIsAddedForCertainAndNothingElse(): void
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [
					dirname(__DIR__, 3) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'projectType' => 'closed',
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
			[
				"KnownLoopPresenter.php:27 Component 'nope' does not exist on KnownLoopPresenter.",
				"SkippedLoopPresenter.php:22 Component 'third' may not exist on SkippedLoopPresenter.",
				"SkippedLoopPresenter.php:23 Component 'nope' does not exist on SkippedLoopPresenter.",
			],
			$findings,
		);
	}

}
