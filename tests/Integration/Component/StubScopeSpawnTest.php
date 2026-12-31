<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function sort;
use function sprintf;
use function strpos;

/**
 * A class of a package is closed until a stub file of the project opens it, for the code of the tests too; a tag on a
 * class of Nette opens nothing.
 */
final class StubScopeSpawnTest extends BaseTestCase
{

	private const PACKAGE = <<<'PHP'
		<?php

		namespace Installed;

		class %s extends \Nette\Application\UI\Control
		{

			protected function createComponentForm(): \Nette\Application\UI\Form
			{
				return new \Nette\Application\UI\Form();
			}

		}
		PHP;

	private const PRESENTER = <<<'PHP'
		<?php

		namespace Project;

		final class %s extends \Nette\Application\UI\Presenter
		{

			public function actionDefault(): void
			{
				$this['opened']['form']->setDefaults([]);
				$this['closed']['form']->setDefaults([]);
			}

			protected function createComponentOpened(): \Installed\OpenedGrid
			{
				return new \Installed\OpenedGrid();
			}

			protected function createComponentClosed(): \Installed\ClosedGrid
			{
				return new \Installed\ClosedGrid();
			}

		}
		PHP;

	private const STUB = <<<'PHP'
		<?php

		namespace Installed;

		/**
		 * @orisai-nette-component-scope parent write form
		 */
		class OpenedGrid
		{
		}
		PHP;

	private const NETTE_STUB = <<<'PHP'
		<?php

		namespace Nette\Application\UI;

		/**
		 * @orisai-nette-component-scope parent any
		 */
		class Control
		{
		}
		PHP;

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('stub-scope');
		$this->project->write('vendor/installed/OpenedGrid.php', sprintf(self::PACKAGE, 'OpenedGrid'));
		$this->project->write('vendor/installed/ClosedGrid.php', sprintf(self::PACKAGE, 'ClosedGrid'));
		$this->project->write('src/HomePresenter.php', sprintf(self::PRESENTER, 'HomePresenter'));
		$this->project->write('tests/TestPresenter.php', sprintf(self::PRESENTER, 'TestPresenter'));
		$this->project->write('grid.stub', self::STUB);
		$this->project->write('nette.stub', self::NETTE_STUB);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAStubFileOpensAClassOfAPackage(): void
	{
		$closed = 'orisai.nette.component.outsideWrite';
		self::assertSame([
			"HomePresenter.php:10 $closed",
			"HomePresenter.php:11 $closed",
			"TestPresenter.php:10 $closed",
			"TestPresenter.php:11 $closed",
		], $this->findings([]));
		self::assertSame([
			"HomePresenter.php:11 $closed",
			"TestPresenter.php:11 $closed",
		], $this->findings(['grid.stub']));
	}

	public function testATagOnAClassOfNetteIsReportedAndOpensNothing(): void
	{
		$closed = 'orisai.nette.component.outsideWrite';
		self::assertSame([
			"HomePresenter.php:11 $closed",
			"TestPresenter.php:11 $closed",
			'nette.stub:8 orisai.nette.component.misplacedTag',
		], $this->findings(['grid.stub', 'nette.stub']));
	}

	/**
	 * @param list<string> $stubs
	 * @return list<string>
	 */
	private function findings(array $stubs): array
	{
		$files = [];
		foreach ($stubs as $stub) {
			$files[] = $this->project->path($stub);
		}

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'level' => 5,
				'projectType' => 'closed',
				'scanDirectories' => [$this->project->path('vendor/installed')],
				'stubFiles' => $files,
				'orisai' => ['trace' => ['testPaths' => [$this->project->path('tests')]]],
			],
			['src', 'tests'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			$identifier = $message['identifier'] ?? '';
			if (strpos($identifier, 'orisai.nette.component.') === 0) {
				$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $identifier;
			}
		}

		sort($findings);

		return $findings;
	}

}
