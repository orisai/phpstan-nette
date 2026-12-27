<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function file;
use function sprintf;
use function trim;
use function ucfirst;

/**
 * A callable kept for later may remove what the factory adds after handing it over; one invoked at the call may not.
 */
final class LaterCallableSpawnTest extends BaseTestCase
{

	private const PAGE = <<<'PHP'
<?php declare(strict_types = 1);

final class Page extends Nette\Application\UI\Control
{

	/** @var list<callable(): void> */
	public array $own = [];

	private Scheduler $scheduler;

	public function __construct(Scheduler $scheduler)
	{
		$this->scheduler = $scheduler;
	}

%s
%s
%s
%s
%s
}

PHP;

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('later-callable');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAKeptCallableMayRemoveWhatIsAddedAfterTheHandOver(): void
	{
		$this->project->write('src/Scheduler.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Scheduler
{

	/** @var list<callable(): void> */
	private array $callbacks = [];

	/** @param callable(): void $callback */
	public function later(callable $callback): void
	{
		$this->callbacks[] = $callback;
	}

	/**
	 * @param callable(): void $callback
	 * @param-immediately-invoked-callable $callback
	 */
	public function now(callable $callback): void
	{
		$callback();
	}

	public function run(): void
	{
		foreach ($this->callbacks as $callback) {
			$callback();
		}
	}

}

PHP);
		$remove = 'static function () use ($form): void { unset($form[\'a\']); }';
		$this->project->write('src/Page.php', sprintf(
			self::PAGE,
			$this->form('later', "\$this->scheduler->later($remove);"),
			$this->form('shutdown', "register_shutdown_function($remove);"),
			$this->form('own', "\$this->own[] = $remove;"),
			$this->form('now', "\$this->scheduler->now($remove);"),
			$this->form('mapped', "array_map($remove, [1]);"),
		));

		self::assertSame(
			[
				"\$this['later']['a']->setRequired(); Form component 'a' may not exist.",
				"\$this['shutdown']['a']->setRequired(); Form component 'a' may not exist.",
				"\$this['own']['a']->setRequired(); Form component 'a' may not exist.",
			],
			$this->findings(),
		);
	}

	private function form(string $name, string $handing): string
	{
		$factory = ucfirst($name);

		return <<<PHP
	protected function createComponent$factory(): Nette\Application\UI\Form
	{
		\$form = new Nette\Application\UI\Form();
		$handing
		\$form->addText('a');

		return \$form;
	}

	public function read$factory(): void
	{
		\$this['$name']['a']->setRequired();
	}

PHP;
	}

	/**
	 * @return list<string>
	 */
	private function findings(): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [dirname(__DIR__, 3) . '/tests/autoload.php'],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		$lines = file($this->project->path('src/Page.php'));
		self::assertIsArray($lines);
		foreach ($result['messages'] as $message) {
			if ($message['identifier'] === 'orisai.nette.component.possiblyNoSuchComponent') {
				$findings[] = trim($lines[$message['line'] - 1]) . ' ' . $message['message'];
			}
		}

		return $findings;
	}

}
