<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_map;
use function sprintf;

/**
 * The reads of a link's target are looked for among calls and created closures (`f(...)`, `f(1, ?)`), which have no
 * arguments to read.
 */
final class CreatedClosureReadsSpawnTest extends BaseTestCase
{

	/**
	 * @dataProvider provideClosures
	 */
	public function testACreatedClosureOfTheTargetReadsNoParameter(int $phpVersion, string $closure, bool $judged): void
	{
		$project = ScratchProject::create('created-closure-reads');
		try {
			$project->write('src/HomePresenter.php', sprintf(<<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Presenter;

final class HomePresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->link('default', ['unknown' => 1]);
		$this->link('default', ['read' => 1]);
		$this->getParameter('read');
		%s
	}

	/**
	 * @param mixed $value
	 */
	public function takes($value, int $other = 0): void
	{
		$this->getParameter('action') === 'default' ? $this->takes(1) : $this->takes(2);
	}

}
PHP, $closure));
			$project->write('loader.php', <<<'PHP'
<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\LinkContainer;

return new LinkContainer('App\*Presenter');
PHP);
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'phpVersion' => $phpVersion,
					'orisai' => ['nette' => ['dic' => ['containerLoader' => $project->path('loader.php')]]],
				],
				['src'],
			);
		} finally {
			$project->cleanup();
		}

		self::assertSame([], $result['errors'], $result['stderr']);
		self::assertSame(
			$judged
				? [
					"12 Link destination 'default' passes parameter 'unknown', which App\\HomePresenter::actionDefault()"
					. ' does not declare and no known code reads.',
				]
				: [],
			array_map(
				static fn (array $message): string => $message['line'] . ' ' . $message['message'],
				$result['messages'],
			),
		);
	}

	/**
	 * @return iterable<string, array{int, string, bool}>
	 */
	public static function provideClosures(): iterable
	{
		yield 'every parameter' => [80_100, '$this->takes($this->takes(...));', true];
		yield 'some parameters' => [80_600, '$this->takes($this->takes(?, 1));', true];
		yield 'some parameters beside the presenter' => [80_600, '$this->takes($this->takes($this, ?));', true];
		yield 'reads of any parameter' => [80_100, '$this->takes($this->getParameter(...));', false];
		yield 'reads of a parameter left out' => [80_600, '$this->takes($this->getParameter(?));', false];
	}

}
