<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function dirname;
use function strpos;

/**
 * A row read by an integer of a tagged replicator is a row it creates on demand, also where its row factory is not known.
 */
final class TaggedReplicatorRowReadSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('tagged-replicator-row-read');
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/Rows.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @orisai-nette-form-replicator 1
 * @orisai-nette-component-generic
 */
final class Rows extends Nette\Forms\Container
{

	public function __construct(callable $factory)
	{
		$factory($this);
	}

}

PHP);
		$this->project->write('src/RowsControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class RowsControl extends Nette\Application\UI\Control
{

	protected function createComponentForm(): Nette\Application\UI\Form
	{
		$form = new Nette\Application\UI\Form();
		$form['known'] = new Rows([$this, 'row']);
		$form['unknown'] = new Rows($this->factory());

		return $form;
	}

	public function row(Nette\Forms\Container $row): void
	{
		$row->addText('name');
	}

	public function read(int $i): void
	{
		$this['form']['unknown'][$i]->getName();
		$this['form']->getComponent('known')[$i]->getName();
		$this['form']->getComponent('unknown')[$i]->getName();
	}

	private function factory(): callable
	{
		return [$this, 'row'];
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testARowReadByAnIntegerExists(): void
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [
					dirname(__DIR__, 4) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'shipmonk.') === 0) {
				continue;
			}

			$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['message'];
		}

		self::assertSame([], $findings);
	}

}
